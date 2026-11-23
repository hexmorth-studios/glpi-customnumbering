<?php

declare(strict_types=1);

require_once '/var/www/glpi/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    $base = dirname(__DIR__) . '/src/';

    require_once $base . 'ReferenceFormatter.php';
    require_once $base . 'ReferenceEligibilityPolicy.php';
    require_once $base . 'ReferenceAllocator.php';

    global $DB;

    if (!$DB instanceof \DBmysql || !$DB->connected) {
        throw new RuntimeException('STOP: Database unavailable.');
    }

    $tables = [
        'configs' =>
            'glpi_plugin_customnumbering_configs',
        'sequences' =>
            'glpi_plugin_customnumbering_sequences',
        'references' =>
            'glpi_plugin_customnumbering_references',
    ];

    $snapshot = static function () use ($DB, $tables): array {
        $state = [];

        foreach ($tables as $name => $table) {
            $state[$name] = [];

            foreach ($DB->request(['FROM' => $table]) as $row) {
                ksort($row);
                $state[$name][] = $row;
            }

            usort(
                $state[$name],
                static fn(array $a, array $b): int =>
                    (int) $a['id'] <=> (int) $b['id']
            );
        }

        return $state;
    };

    $find = static function (
        string $table,
        array $where
    ) use ($DB): ?array {
        $row = $DB->request([
            'FROM' => $table,
            'WHERE' => $where,
            'LIMIT' => 1,
        ])->current();

        return is_array($row) ? $row : null;
    };

    $updateConfig = static function (
        string $type,
        array $values
    ) use ($DB, $tables): void {
        if ($DB->update(
            $tables['configs'],
            $values,
            ['record_type' => $type]
        ) === false) {
            throw new RuntimeException(
                "STOP: Temporary configuration update failed: $type"
            );
        }
    };

    $passed = 0;

    $check = static function (
        bool $condition,
        string $description
    ) use (&$passed): void {
        if (!$condition) {
            throw new RuntimeException(
                "STOP: $description"
            );
        }

        echo "PASS: $description\n";
        $passed++;
    };

    $types = [
        'incident' => ['Ticket', 'glpi_tickets'],
        'request' => ['Ticket', 'glpi_tickets'],
        'change' => ['Change', 'glpi_changes'],
        'problem' => ['Problem', 'glpi_problems'],
    ];

    echo "=== VERIFY PERSISTENT BASELINE ===\n";

    $before = $snapshot();

    $check(
        count($before['configs']) === 4 &&
        count($before['sequences']) === 4 &&
        count($before['references']) >= 2,
        'Existing configurations, sequences and references present'
    );

    foreach ([2 => 'INC-000001', 3 => 'TEST-000002']
             as $ticketId => $expectedReference) {
        $row = $find(
            $tables['references'],
            ['itemtype' => 'Ticket', 'items_id' => $ticketId]
        );

        $check(
            is_array($row) &&
            $row['reference'] === $expectedReference,
            "Original Ticket #$ticketId reference preserved"
        );
    }

    $allocator =
        \GlpiPlugin\Customnumbering\ReferenceAllocator::class;

    echo "=== BEGIN ROLLBACK-ONLY TRANSACTION ===\n";

    $DB->beginTransaction();

    try {
        foreach ($types as $indexType => [$itemType, $coreTable]) {
            $typeIndex = array_search(
                $indexType,
                array_keys($types),
                true
            );

            $baseId = 900000000100 + $typeIndex * 100;
            $minimum = $baseId + 1;
            $atId = $minimum;
            $aboveId = $minimum + 1;
            $futureId = $minimum + 2;

            echo "=== TEST $indexType ===\n";

            foreach (
                [$baseId, $atId, $aboveId, $futureId]
                as $syntheticId
            ) {
                $check(
                    $find(
                        $coreTable,
                        ['id' => $syntheticId]
                    ) === null &&
                    $find(
                        $tables['references'],
                        [
                            'itemtype' => $itemType,
                            'items_id' => $syntheticId,
                        ]
                    ) === null,
                    "$indexType synthetic ID $syntheticId unused"
                );
            }

            $config = $find(
                $tables['configs'],
                ['record_type' => $indexType]
            );

            $sequence = $find(
                $tables['sequences'],
                ['record_type' => $indexType]
            );

            $check(
                is_array($config) &&
                is_array($sequence) &&
                (int) $config['is_enabled'] === 1,
                "$indexType has enabled configuration and counter"
            );

            $initialCounter = (int) $sequence['next_number'];

            $updateConfig(
                $indexType,
                ['min_glpi_id' => $minimum]
            );

            // Below threshold: no reference and no counter change.
            $below = $allocator::allocate(
                $DB,
                $indexType,
                $itemType,
                $baseId
            );

            $sequence = $find(
                $tables['sequences'],
                ['record_type' => $indexType]
            );

            $check(
                $below === null &&
                (int) $sequence['next_number'] === $initialCounter &&
                $find(
                    $tables['references'],
                    [
                        'itemtype' => $itemType,
                        'items_id' => $baseId,
                    ]
                ) === null,
                "$indexType below threshold does not consume counter"
            );

            // Exactly at threshold: use first available number.
            $expectedAt =
                \GlpiPlugin\Customnumbering\ReferenceFormatter::format(
                    (string) $config['prefix'],
                    $initialCounter,
                    (int) $config['digits']
                );

            $at = $allocator::allocate(
                $DB,
                $indexType,
                $itemType,
                $atId
            );

            $sequence = $find(
                $tables['sequences'],
                ['record_type' => $indexType]
            );

            $check(
                $at === $expectedAt &&
                (int) $sequence['next_number'] === $initialCounter + 1,
                "$indexType threshold boundary allocates once"
            );

            // Above threshold: use the following number.
            $expectedAbove =
                \GlpiPlugin\Customnumbering\ReferenceFormatter::format(
                    (string) $config['prefix'],
                    $initialCounter + 1,
                    (int) $config['digits']
                );

            $above = $allocator::allocate(
                $DB,
                $indexType,
                $itemType,
                $aboveId
            );

            $sequence = $find(
                $tables['sequences'],
                ['record_type' => $indexType]
            );

            $check(
                $above === $expectedAbove &&
                (int) $sequence['next_number'] === $initialCounter + 2,
                "$indexType above threshold allocates once"
            );

            $assigned = $find(
                $tables['references'],
                [
                    'itemtype' => $itemType,
                    'items_id' => $atId,
                ]
            );

            $check(
                is_array($assigned) &&
                $assigned['reference'] === $at,
                "$indexType reference recorded correctly"
            );

            // A previously assigned reference survives a
            // subsequent threshold change.
            $updateConfig(
                $indexType,
                ['min_glpi_id' => $futureId + 100]
            );

            $repeated = $allocator::allocate(
                $DB,
                $indexType,
                $itemType,
                $atId
            );

            $sequence = $find(
                $tables['sequences'],
                ['record_type' => $indexType]
            );

            $check(
                $repeated === $at &&
                (int) $sequence['next_number'] === $initialCounter + 2,
                "$indexType assigned reference remains immutable"
            );

            // Disabled numbering must also preserve the counter.
            $updateConfig(
                $indexType,
                [
                    'min_glpi_id' => $minimum,
                    'is_enabled' => 0,
                ]
            );

            $disabled = $allocator::allocate(
                $DB,
                $indexType,
                $itemType,
                $futureId
            );

            $stillAssigned = $allocator::allocate(
                $DB,
                $indexType,
                $itemType,
                $atId
            );

            $sequence = $find(
                $tables['sequences'],
                ['record_type' => $indexType]
            );

            $check(
                $disabled === null &&
                $stillAssigned === $at &&
                (int) $sequence['next_number'] === $initialCounter + 2,
                "$indexType disabled numbering preserves history"
            );
        }

        echo "=== VERIFY EXISTING REAL REFERENCE ===\n";

        $realReference = $allocator::allocate(
            $DB,
            'incident',
            'Ticket',
            2
        );

        $check(
            $realReference === 'INC-000001',
            'Ticket #2 retains its original issued reference'
        );

    } finally {
        echo "=== ROLLBACK TEST TRANSACTION ===\n";
        $DB->rollBack();
        echo "Outer test transaction rolled back.\n";
    }

    echo "=== VERIFY NO TEST ROWS RETAINED ===\n";

    $after = $snapshot();

    $check(
        $after === $before,
        'All configurations, counters and reference rows unchanged'
    );

    echo "ReferenceEligibilityIntegrationTest: " .
        "$passed checks PASS.\n";
    echo "No temporary references retained.\n";

} finally {
    $kernel->shutdown();
}
