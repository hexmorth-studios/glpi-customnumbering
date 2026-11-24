<?php

declare(strict_types=1);

$glpiRoot = dirname(__DIR__, 3);
$pluginRoot = dirname(__DIR__);

require_once $glpiRoot . '/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    require_once $pluginRoot . '/src/ReferenceFormatter.php';
    require_once $pluginRoot . '/src/ConfigurationValidator.php';
    require_once $pluginRoot . '/src/CounterPolicy.php';
    require_once $pluginRoot . '/src/ConfigurationLockPolicy.php';
    require_once $pluginRoot . '/src/ConfigurationConflictPolicy.php';
    require_once $pluginRoot . '/src/ConfigurationStore.php';

    global $DB;

    if (!$DB instanceof \DBmysql || !$DB->connected) {
        throw new \RuntimeException('GLPI database unavailable.');
    }

    $tables = [
        'glpi_plugin_customnumbering_configs',
        'glpi_plugin_customnumbering_sequences',
        'glpi_plugin_customnumbering_references',
    ];

    $countRows = static function (string $table) use ($DB): int {
        return count($DB->request(['FROM' => $table]));
    };

    $getRow = static function (
        string $table,
        string $type
    ) use ($DB): ?array {
        return $DB->request([
            'FROM' => $table,
            'WHERE' => ['record_type' => $type],
            'LIMIT' => 1,
        ])->current();
    };

    $check = static function (bool $condition, string $label): void {
        if (!$condition) {
            throw new \RuntimeException("FAIL: {$label}");
        }
        echo "PASS: {$label}\n";
    };

    // This test performs COMMITTED configuration writes.
    // Never run it against production or retained browser-test data.
    if (getenv('GLPI_CUSTOMNUMBERING_SCRATCH_DB_TEST') !==
        'ALLOW_COMMITTED_WRITES') {
        throw new \RuntimeException(
            'STOP: Explicit disposable database authorisation required.'
        );
    }

    $dbNameStatement = $DB->prepare(
        'SELECT DATABASE() AS scratch_name'
    );

    if ($dbNameStatement === false) {
        throw new \RuntimeException(
            'STOP: Cannot inspect database identity.'
        );
    }

    $databaseRow = null;

    try {
        if (!$dbNameStatement->execute()) {
            throw new \RuntimeException(
                'STOP: Database identity query failed.'
            );
        }

        $result = $dbNameStatement->get_result();

        if ($result === false) {
            throw new \RuntimeException(
                'STOP: Cannot read database identity.'
            );
        }

        $databaseRow = $result->fetch_assoc();
        $result->free();
    } finally {
        $dbNameStatement->close();
    }

    $databaseName = (string) ($databaseRow['scratch_name'] ?? '');

    if (preg_match(
        '/\Aglpi_customnumbering_scratch_[a-z0-9_]+\z/D',
        $databaseName
    ) !== 1) {
        throw new \RuntimeException(
            'STOP: Database is not a named Custom Numbering scratch DB.'
        );
    }

    echo "PASS: Explicit scratch database: {$databaseName}\n";

    foreach ($tables as $table) {
        if ($countRows($table) !== 0) {
            throw new \RuntimeException(
                "STOP: Table is not empty: {$table}"
            );
        }
    }

    echo "PASS: Plugin tables initially empty\n";

    // ConfigurationStore owns and commits its transactions.
    // This test may run only against the gated scratch database.
    try {
        $configs = $tables[0];
        $sequences = $tables[1];

        // Test 1: First-time configuration.
        \GlpiPlugin\Customnumbering\ConfigurationStore::save(
            $DB, 'incident', 'I-', '6', '1', true
        );

        $config = $getRow($configs, 'incident');
        $sequence = $getRow($sequences, 'incident');

        $check(
            $config !== null &&
            $sequence !== null &&
            $config['prefix'] === 'I-' &&
            (int) $sequence['next_number'] === 1,
            'Initial configuration saved'
        );

        // Test 2: Starting number editable before allocation.
        \GlpiPlugin\Customnumbering\ConfigurationStore::save(
            $DB, 'incident', 'I-', '6', '5', true
        );

        $sequence = $getRow($sequences, 'incident');

        $check(
            (int) $sequence['next_number'] === 5,
            'Starting number changed before allocation'
        );

        // Simulate counter advancement inside this transaction.
        $DB->update(
            $sequences,
            ['next_number' => 123],
            ['record_type' => 'incident']
        );

        // Test 3: Edit prefix and digits without resetting counter.
        \GlpiPlugin\Customnumbering\ConfigurationStore::save(
            $DB, 'incident', 'INC-', '8', '5', true
        );

        $config = $getRow($configs, 'incident');
        $sequence = $getRow($sequences, 'incident');

        $check(
            $config['prefix'] === 'INC-' &&
            (int) $config['digits'] === 8 &&
            (int) $sequence['next_number'] === 123,
            'Prefix and width changed; counter preserved'
        );

        // Test 4: Reject a counter reset after advancement.
        $rejected = false;

        try {
            \GlpiPlugin\Customnumbering\ConfigurationStore::save(
                $DB, 'incident', 'INC-', '8', '50', true
            );
        } catch (\RuntimeException $e) {
            $rejected = true;
        }

        $check($rejected, 'Unsafe counter reset rejected');

        // Test 5: Reject reducing width below next number.
        $rejected = false;

        try {
            \GlpiPlugin\Customnumbering\ConfigurationStore::save(
                $DB, 'incident', 'INC-', '2', '5', true
            );
        } catch (\InvalidArgumentException $e) {
            $rejected = true;
        }

        $check($rejected, 'Insufficient digit width rejected');

        // Test 6: Independent Request configuration.
        \GlpiPlugin\Customnumbering\ConfigurationStore::save(
            $DB, 'request', 'REQ/', '4', '10', false
        );

        $request = $getRow($configs, 'request');
        $requestSequence = $getRow($sequences, 'request');

        $check(
            $request !== null &&
            (int) $request['is_enabled'] === 0 &&
            (int) $requestSequence['next_number'] === 10,
            'Independent disabled Request configuration saved'
        );

    } catch (\Throwable $e) {
        throw new \RuntimeException(
            'FAIL: Discard the scratch database before retrying.',
            0,
            $e
        );
    }

    $check(
        $countRows($configs) === 2,
        'Two configurations committed'
    );

    $check(
        $countRows($sequences) === 2,
        'Two sequences committed'
    );

    $check(
        $countRows($tables[2]) === 0,
        'No references created'
    );

    echo "ConfigurationStoreIntegrationTest PASS.\n";
    echo "INFO: Discard the isolated scratch database.\n";

} finally {
    $kernel->shutdown();
}
