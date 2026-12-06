<?php

declare(strict_types=1);

/**
 * Database-backed post-assignment numbering invariants.
 *
 * Requires the disposable scratch fixtures created by the
 * ConfigurationStoreIntegrationTest.
 *
 * This test commits changes and must never run on production.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if (getenv('GLPI_CUSTOMNUMBERING_POST_ASSIGNMENT_TEST') !== 'ALLOW_SCRATCH_WRITES') {
    throw new RuntimeException(
        'STOP: Post-assignment scratch test authorisation required.'
    );
}

require_once '/var/www/glpi/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    $base = dirname(__DIR__) . '/src/';

    foreach ([
        'ReferenceFormatter.php',
        'ReferenceEligibilityPolicy.php',
        'ReferenceAllocator.php',
        'ConfigurationValidator.php',
        'CounterPolicy.php',
        'ConfigurationLockPolicy.php',
        'ConfigurationConflictPolicy.php',
        'ConfigurationStore.php',
    ] as $file) {
        require_once $base . $file;
    }

    global $DB;

    if (!$DB instanceof \DBmysql || !$DB->connected) {
        throw new RuntimeException('STOP: GLPI database unavailable.');
    }

    if (getenv('GLPI_DB_HOST') !== 'db') {
        throw new RuntimeException('STOP: Unexpected database host.');
    }

    $statement = $DB->prepare(
        'SELECT DATABASE() AS scratch_name'
    );

    if ($statement === false) {
        throw new RuntimeException(
            'STOP: Database identity query unavailable.'
        );
    }

    try {
        if (!$statement->execute()) {
            throw new RuntimeException(
                'STOP: Database identity query failed.'
            );
        }

        $result = $statement->get_result();

        if ($result === false) {
            throw new RuntimeException(
                'STOP: Database identity result unavailable.'
            );
        }

        $dbRow = $result->fetch_assoc();
        $result->free();
    } finally {
        $statement->close();
    }

    $dbName = (string) ($dbRow['scratch_name'] ?? '');

    if (
        preg_match(
            '/\Aglpi_customnumbering_scratch_[a-z0-9_]+\z/D',
            $dbName
        ) !== 1 ||
        getenv('GLPI_DB_NAME') !== $dbName
    ) {
        throw new RuntimeException(
            'STOP: Not the expected scratch database.'
        );
    }

    echo "PASS: Explicit scratch database: {$dbName}\n";

    $tables = [
        'configs' =>
            'glpi_plugin_customnumbering_configs',
        'sequences' =>
            'glpi_plugin_customnumbering_sequences',
        'references' =>
            'glpi_plugin_customnumbering_references',
    ];

    $check = static function (
        bool $condition,
        string $label
    ): void {
        if (!$condition) {
            throw new RuntimeException("FAIL: {$label}");
        }

        echo "PASS: {$label}\n";
    };

    $rows = static function (
        string $table
    ) use ($DB): array {
        $result = [];

        foreach ($DB->request(['FROM' => $table]) as $row) {
            ksort($row);
            $result[] = $row;
        }

        usort(
            $result,
            static fn (array $a, array $b): int =>
                strcmp(
                    json_encode($a, JSON_THROW_ON_ERROR),
                    json_encode($b, JSON_THROW_ON_ERROR)
                )
        );

        return $result;
    };

    $snapshot = static function () use (
        $rows,
        $tables
    ): string {
        $state = [];

        foreach ($tables as $label => $table) {
            $state[$label] = $rows($table);
        }

        return json_encode($state, JSON_THROW_ON_ERROR);
    };

    $byType = static function (
        string $table,
        string $type
    ) use ($DB): ?array {
        $row = $DB->request([
            'FROM' => $table,
            'WHERE' => ['record_type' => $type],
            'LIMIT' => 1,
        ])->current();

        return is_array($row) ? $row : null;
    };

    $getReference = static function (
        int $id
    ) use ($DB, $tables): ?array {
        $row = $DB->request([
            'FROM' => $tables['references'],
            'WHERE' => [
                'itemtype' => 'Ticket',
                'items_id' => $id,
            ],
            'LIMIT' => 1,
        ])->current();

        return is_array($row) ? $row : null;
    };

    echo "=== VERIFY INITIAL TEST FIXTURES ===\n";

    $check(
        count($rows($tables['configs'])) === 2 &&
        count($rows($tables['sequences'])) === 2 &&
        count($rows($tables['references'])) === 0,
        'Expected P47 fixture counts: 2 / 2 / 0'
    );

    $incident = $byType($tables['configs'], 'incident');
    $sequence = $byType($tables['sequences'], 'incident');

    $request = $byType($tables['configs'], 'request');
    $requestSequence = $byType(
        $tables['sequences'],
        'request'
    );

    $check(
        $incident !== null &&
        $sequence !== null &&
        $incident['prefix'] === 'INC-' &&
        (int) $incident['digits'] === 8 &&
        (int) $incident['start_number'] === 5 &&
        (int) $incident['min_glpi_id'] === 1 &&
        (int) $incident['is_enabled'] === 1 &&
        (int) $sequence['next_number'] === 123,
        'Incident fixture matches expected settings'
    );

    $check(
        $request !== null &&
        $requestSequence !== null &&
        $request['prefix'] === 'REQ/' &&
        (int) $request['is_enabled'] === 0 &&
        (int) $requestSequence['next_number'] === 10,
        'Independent Request fixture verified'
    );

    $allocator =
        \GlpiPlugin\Customnumbering\ReferenceAllocator::class;

    $store =
        \GlpiPlugin\Customnumbering\ConfigurationStore::class;

    // Synthetic ID is used only for isolated allocator testing.
    $itemId = 900000000123;

    echo "=== FIRST REFERENCE ASSIGNMENT ===\n";

    $issued = $allocator::allocate(
        $DB,
        'incident',
        'Ticket',
        $itemId
    );

    $check(
        $issued === 'INC-00000123',
        'First Incident reference issued'
    );

    $check(
        (int) (
            $byType(
                $tables['sequences'],
                'incident'
            )['next_number'] ?? 0
        ) === 124,
        'Incident sequence advanced exactly once'
    );

    $check(
        $getReference($itemId) !== null &&
        count($rows($tables['references'])) === 1,
        'Exactly one reference stored'
    );

    $baseline = $snapshot();

    echo "=== VERIFY FOUR IMMUTABLE SETTINGS ===\n";

    $attempts = [
        ['prefix', 'DIFFERENT-', '8', '5', '1'],
        ['digit width', 'INC-', '9', '5', '1'],
        ['initial sequence', 'INC-', '8', '6', '1'],
        ['minimum GLPI ID', 'INC-', '8', '5', '2'],
    ];

    foreach (
        $attempts as [
            $label,
            $prefix,
            $digits,
            $start,
            $minimum
        ]
    ) {
        $rejected = false;

        try {
            $store::save(
                $DB,
                'incident',
                $prefix,
                $digits,
                $start,
                true,
                $minimum
            );
        } catch (\InvalidArgumentException $error) {
            $rejected = true;
        }

        $check(
            $rejected,
            "Post-assignment {$label} change rejected"
        );

        $check(
            $snapshot() === $baseline,
            "Rejected {$label} change preserved all plugin data"
        );
    }

    echo "=== VERIFY IDEMPOTENT ALLOCATION ===\n";

    $replayed = $allocator::allocate(
        $DB,
        'incident',
        'Ticket',
        $itemId
    );

    $check(
        $replayed === $issued &&
        $snapshot() === $baseline,
        'Repeated allocation returns existing reference'
    );

    echo "=== VERIFY ENABLE/DISABLE POLICY ===\n";

    $store::save(
        $DB,
        'incident',
        'INC-',
        '8',
        '5',
        false,
        '1'
    );

    $check(
        (int) (
            $byType(
                $tables['configs'],
                'incident'
            )['is_enabled'] ?? -1
        ) === 0,
        'Numbering can be disabled after assignment'
    );

    $disabledState = $snapshot();

    $newWhenDisabled = $allocator::allocate(
        $DB,
        'incident',
        'Ticket',
        $itemId + 1
    );

    $check(
        $newWhenDisabled === null &&
        $snapshot() === $disabledState,
        'Disabled numbering consumes no sequence number'
    );

    $existingWhenDisabled = $allocator::allocate(
        $DB,
        'incident',
        'Ticket',
        $itemId
    );

    $check(
        $existingWhenDisabled === $issued &&
        $snapshot() === $disabledState,
        'Previously issued reference survives disabling'
    );

    $store::save(
        $DB,
        'incident',
        'INC-',
        '8',
        '5',
        true,
        '1'
    );

    $check(
        (int) (
            $byType(
                $tables['configs'],
                'incident'
            )['is_enabled'] ?? -1
        ) === 1,
        'Numbering can be re-enabled after assignment'
    );

    echo "=== VERIFY FINAL DATABASE INVARIANTS ===\n";

    $check(
        (int) (
            $byType(
                $tables['sequences'],
                'incident'
            )['next_number'] ?? 0
        ) === 124 &&
        count($rows($tables['references'])) === 1 &&
        ($getReference($itemId)['reference'] ?? null) === $issued,
        'Original reference and counter preserved'
    );

    $check(
        $byType($tables['configs'], 'request') == $request &&
        $byType(
            $tables['sequences'],
            'request'
        ) == $requestSequence,
        'Independent Request state unchanged'
    );

    echo "=== VERIFY ENABLE/DISABLE AFTER EXHAUSTION ===\n";

    $store::save($DB, 'request', 'REQ/', '1', '9', true);
    $lastItemId = $itemId + 2;
    $lastReference = $allocator::allocate($DB, 'request', 'Ticket', $lastItemId);

    $exhaustedConfig = $byType($tables['configs'], 'request');
    $exhaustedSequence = $byType($tables['sequences'], 'request');
    $issuedReferences = $rows($tables['references']);

    $check(
        $lastReference === 'REQ/9' &&
        ($getReference($lastItemId)['reference'] ?? null) === $lastReference &&
        $exhaustedConfig !== null &&
        (int) ($exhaustedSequence['next_number'] ?? 0) === 10,
        'The final reference was issued and the counter is exhausted'
    );

    foreach ([false, true] as $enabled) {
        $store::save($DB, 'request', 'REQ/', '1', '9', $enabled);
        $savedConfig = $byType($tables['configs'], 'request');
        $switch = ['is_enabled' => true];

        $check(
            $savedConfig !== null &&
            (int) $savedConfig['is_enabled'] === (int) $enabled &&
            array_diff_key($savedConfig, $switch) ===
                array_diff_key($exhaustedConfig, $switch) &&
            $byType($tables['sequences'], 'request') === $exhaustedSequence &&
            $rows($tables['references']) === $issuedReferences,
            ($enabled ? 'Re-enabling' : 'Disabling') .
            ' an exhausted type changes only its enabled setting'
        );
    }

    $exhaustedState = $snapshot();
    $rejected = false;

    try {
        $allocator::allocate($DB, 'request', 'Ticket', $lastItemId + 1);
    } catch (\InvalidArgumentException $error) {
        $rejected = $error->getMessage() === 'Sequence exceeds configured digit length.';
    }

    $check(
        $rejected && $snapshot() === $exhaustedState,
        'An exhausted sequence cannot allocate or advance after re-enabling'
    );

    echo "=== ConfigurationPostAssignmentIntegrationTest PASS ===\n";
    echo "INFO: Two test references remain in scratch database.\n";
    echo "INFO: Scratch database must be discarded after testing.\n";

} finally {
    $kernel->shutdown();
}
