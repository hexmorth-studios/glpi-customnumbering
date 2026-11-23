<?php

declare(strict_types=1);

/**
 * Concurrent configuration-save test worker.
 *
 * Development testing only.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('CLI execution only.');
}

$prefix = $argv[1] ?? '';

if (!in_array($prefix, ['TEST-A-', 'TEST-B-'], true)) {
    throw new RuntimeException('Invalid test prefix.');
}

require_once '/var/www/glpi/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    $base = dirname(__DIR__) . '/src/';

    foreach ([
        'ReferenceFormatter.php',
        'ConfigurationValidator.php',
        'CounterPolicy.php',
        'ConfigurationStore.php',
    ] as $file) {
        require_once $base . $file;
    }

    global $DB;

    if (!$DB instanceof \DBmysql || !$DB->connected) {
        throw new RuntimeException('Database unavailable.');
    }

    $signal = __DIR__ . '/.GLPI-T4-start';

    echo "READY: {$prefix}\n";
    fflush(STDOUT);

    $started = false;

    for ($i = 0; $i < 200; $i++) {
        clearstatcache(true, $signal);

        if (is_file($signal)) {
            $started = true;
            break;
        }

        usleep(100000);
    }

    if (!$started) {
        throw new RuntimeException(
            'STOP: Test start signal not received.'
        );
    }

    \GlpiPlugin\Customnumbering\ConfigurationStore::save(
        $DB,
        'incident',
        $prefix,
        '6',
        '1',
        true
    );

    echo "SAVED: {$prefix}\n";

} finally {
    $kernel->shutdown();
}
