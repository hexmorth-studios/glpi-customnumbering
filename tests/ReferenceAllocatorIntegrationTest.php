<?php

declare(strict_types=1);

require_once '/var/www/glpi/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    $base = dirname(__DIR__) . '/src/';

    require_once $base . 'ReferenceFormatter.php';
    require_once $base . 'ReferenceAllocator.php';

    global $DB;

    if (!$DB instanceof \DBmysql || !$DB->connected) {
        throw new RuntimeException('STOP: GLPI database unavailable.');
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
                static fn($a, $b): int =>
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

    $check = static function (
        bool $condition,
        string $description
    ): void {
        if (!$condition) {
            throw new RuntimeException("STOP: $description");
        }

        echo "PASS: $description\n";
    };

    echo "=== VERIFY LIVE CONFIGURATION BASELINE ===\n";

    $before = $snapshot();

    $expected = [
        'incident' => 'Ticket',
        'request' => 'Ticket',
        'change' => 'Change',
        'problem' => 'Problem',
    ];

    $check(
        count($before['configs']) === 4 &&
        count($before['sequences']) === 4 &&
        count($before['references']) === 0,
        'Four configured types and no existing references'
    );

    foreach ($expected as $type => $itemType) {
        $config = $find(
            $tables['configs'],
            ['record_type' => $type]
        );

        $sequence = $find(
            $tables['sequences'],
            ['record_type' => $type]
        );

        $check(
            is_array($config) &&
            is_array($sequence) &&
            (int) $config['is_enabled'] === 1,
            "Enabled configuration and sequence: $type"
        );
    }

    $allocator =
        \GlpiPlugin\Customnumbering\ReferenceAllocator::class;

    echo "=== VERIFY INVALID TARGET REJECTION ===\n";

    foreach ([
        ['unknown', 'Ticket', 1],
        ['incident', 'Change', 1],
        ['incident', 'Ticket', 0],
    ] as [$type, $itemType, $itemId]) {
        $rejected = false;

        try {
            $allocator::allocate($DB, $type, $itemType, $itemId);
        } catch (InvalidArgumentException $error) {
            $rejected = true;
        }

        $check(
            $rejected,
            "Invalid target rejected: $type / $itemType / $itemId"
        );
    }

    echo "=== BEGIN ROLLBACK-ONLY TEST TRANSACTION ===\n";

    $DB->beginTransaction();

    try {
        $assigned = [];
        $ids = [
            'incident' => 900000000001,
            'request' => 900000000002,
            'change' => 900000000003,
            'problem' => 900000000004,
        ];

        foreach ($expected as $type => $itemType) {
            $config = $find(
                $tables['configs'],
                ['record_type' => $type]
            );

            $sequence = $find(
                $tables['sequences'],
                ['record_type' => $type]
            );

            $current = (int) $sequence['next_number'];

            $anticipated =
                \GlpiPlugin\Customnumbering\ReferenceFormatter::format(
                    (string) $config['prefix'],
                    $current,
                    (int) $config['digits']
                );

            $actual = $allocator::allocate(
                $DB,
                $type,
                $itemType,
                $ids[$type]
            );

            $check(
                $actual === $anticipated,
                "Reference generated correctly: $type"
            );

            $repeated = $allocator::allocate(
                $DB,
                $type,
                $itemType,
                $ids[$type]
            );

            $check(
                $repeated === $actual,
                "Original reference returned on repeat: $type"
            );

            $updatedSequence = $find(
                $tables['sequences'],
                ['record_type' => $type]
            );

            $check(
                (int) $updatedSequence['next_number'] === $current + 1,
                "Counter advanced exactly once: $type"
            );

            $referenceRow = $find(
                $tables['references'],
                [
                    'itemtype' => $itemType,
                    'items_id' => $ids[$type],
                ]
            );

            $check(
                is_array($referenceRow) &&
                $referenceRow['reference'] === $actual &&
                $referenceRow['record_type'] === $type &&
                (int) $referenceRow['sequence_number'] === $current,
                "Immutable reference row recorded: $type"
            );

            $assigned[$type] = $actual;
        }

        echo "=== VERIFY DISABLED NUMBERING ===\n";

        if ($DB->update(
            $tables['configs'],
            ['is_enabled' => 0],
            ['record_type' => 'problem']
        ) === false) {
            throw new RuntimeException('STOP: Test setup failed.');
        }

        $beforeDisabled = $find(
            $tables['sequences'],
            ['record_type' => 'problem']
        );

        $disabled = $allocator::allocate(
            $DB,
            'problem',
            'Problem',
            900000000005
        );

        $check(
            $disabled === null,
            'Disabled type does not generate a new reference'
        );

        $original = $allocator::allocate(
            $DB,
            'problem',
            'Problem',
            $ids['problem']
        );

        $check(
            $original === $assigned['problem'],
            'Previously generated reference remains immutable'
        );

        $afterDisabled = $find(
            $tables['sequences'],
            ['record_type' => 'problem']
        );

        $check(
            $afterDisabled['next_number'] ===
                $beforeDisabled['next_number'],
            'Disabled type does not advance its counter'
        );

        $check(
            count($DB->request([
                'FROM' => $tables['references'],
            ])) === 4,
            'Exactly four temporary references created'
        );

    } finally {
        echo "=== ROLLBACK ALL TEST ALLOCATIONS ===\n";
        $DB->rollBack();
        echo "PASS: Outer transaction rolled back.\n";
    }

    echo "=== VERIFY ORIGINAL DATABASE STATE ===\n";

    $after = $snapshot();

    $check(
        $after === $before,
        'All configuration, sequence and reference rows unchanged'
    );

    echo "GLPI-029-P2 integration PASS.\n";
    echo "No test references retained.\n";

} finally {
    $kernel->shutdown();
}
