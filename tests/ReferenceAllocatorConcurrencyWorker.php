<?php

declare(strict_types=1);

/**
 * Two-process reference allocation test.
 *
 * Both workers use outer transactions that are rolled back.
 * No existing GLPI record is modified.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('CLI only.');
}

$role = $argv[1] ?? '';

if (!in_array($role, ['A', 'B'], true)) {
    throw new RuntimeException('Invalid worker role.');
}

require_once '/var/www/glpi/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    $base = dirname(__DIR__) . '/src/';

    require_once $base . 'ReferenceFormatter.php';
    require_once $base . 'ReferenceAllocator.php';

    global $DB;

    if (!$DB instanceof \DBmysql || !$DB->connected) {
        throw new RuntimeException('GLPI database unavailable.');
    }

    $allocator =
        \GlpiPlugin\Customnumbering\ReferenceAllocator::class;

    // Synthetic ID: no GLPI Ticket is created.
    $itemId = 900000000011;

    $DB->beginTransaction();

    try {
        if ($role === 'A') {
            $reference = $allocator::allocate(
                $DB,
                'incident',
                'Ticket',
                $itemId
            );

            if (!is_string($reference)) {
                throw new RuntimeException(
                    'Worker A did not allocate a reference.'
                );
            }

            echo "A_ALLOCATED: {$reference}\n";
            fflush(STDOUT);

            // Keep A's outer transaction open until the
            // test controller authorises its rollback.
            $signal = __DIR__ .
                '/.GLPI-029-P3-release-A';

            $released = false;

            for ($i = 0; $i < 200; $i++) {
                clearstatcache(true, $signal);

                if (is_file($signal)) {
                    $released = true;
                    break;
                }

                usleep(100000);
            }

            if (!$released) {
                throw new RuntimeException(
                    'STOP: Release signal timed out.'
                );
            }

            echo "A_RELEASE_SIGNAL_RECEIVED\n";
        } else {
            echo "B_ATTEMPTING\n";
            fflush(STDOUT);

            $reference = $allocator::allocate(
                $DB,
                'incident',
                'Ticket',
                $itemId
            );

            if (!is_string($reference)) {
                throw new RuntimeException(
                    'Worker B did not allocate a reference.'
                );
            }

            echo "B_ALLOCATED: {$reference}\n";
            fflush(STDOUT);

            $repeated = $allocator::allocate(
                $DB,
                'incident',
                'Ticket',
                $itemId
            );

            if ($repeated !== $reference) {
                throw new RuntimeException(
                    'STOP: Worker B idempotency failed.'
                );
            }

            echo "B_IDEMPOTENCY_PASS\n";
        }
    } finally {
        $DB->rollBack();
        echo "{$role}_ROLLED_BACK\n";
        fflush(STDOUT);
    }
} finally {
    $kernel->shutdown();
}
