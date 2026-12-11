<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\ReferenceFormatter;
use GlpiPlugin\Customnumbering\SeriesOperation;
use GlpiPlugin\Customnumbering\SeriesNamespace;
use GlpiPlugin\Customnumbering\StorageMigration;
use GlpiPlugin\Customnumbering\StorageSchema;
use GlpiPlugin\Customnumbering\TransactionState;

$root = getenv('GLPI_CUSTOMNUMBERING_M6C_ROOT');
$socket = ini_get('mysqli.default_socket');
if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M6C') !== 'ALLOW_DISPOSABLE_COMPATIBILITY'
    || !$root || !is_file("$root/vendor/autoload.php") || !str_starts_with($socket, dirname($root) . '/run/')
    || !file_exists($socket) || filetype($socket) !== 'socket') {
    throw new RuntimeException('Use the private compatibility fixture.');
}
require "$root/vendor/autoload.php";
(new \Glpi\Kernel\Kernel())->boot();
[$schema, $private, $serverSocket] = $DB->doQuery('SELECT DATABASE(), @@skip_networking, @@socket')->fetch_row();
if (!in_array($schema, ['cn_m6b_perf', 'cn_m6c_mysql'], true) || (int) $private !== 1 || $serverSocket !== $socket
    || !Plugin::isPluginActive('customnumbering') || !StorageSchema::isReady($DB)) {
    throw new RuntimeException('Unexpected compatibility fixture.');
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

check(TransactionState::isIdle($DB), 'An idle database session passes the transaction guard');
foreach (['START TRANSACTION', 'START TRANSACTION READ ONLY'] as $sql) {
    $DB->doQuery($sql);
    try {
        check(!TransactionState::isIdle($DB), "$sql is treated as an active transaction");
        $callbackRan = false;
        try {
            StorageMigration::run($DB, static function () use (&$callbackRan): void {
                $callbackRan = true;
            });
            throw new LogicException('Migration unexpectedly entered the active transaction.');
        } catch (RuntimeException $error) {
            check(!$callbackRan && str_contains($error->getMessage(), 'idle primary')
                && !TransactionState::isIdle($DB), 'Migration rejects the open transaction without ending it');
        }
    } finally {
        $DB->doQuery('ROLLBACK');
    }
}
check(TransactionState::isIdle($DB), 'A rollback restores the idle session');
$large = (string) $DB->doQuery('SELECT CAST(999999999999999999 AS UNSIGNED)')->fetch_row()[0];
check($large === '999999999999999999' && ReferenceFormatter::format('CN-', (int) $large, 18) === "CN-$large",
    'Native database and formatter preserve an exact 18-digit integer');

$current = SeriesOperation::current($DB, 'incident');
$caseVariant = strtolower($current['prefix']);
if ($caseVariant === $current['prefix']) {
    $caseVariant = strtoupper($current['prefix']);
}
if ($caseVariant === $current['prefix']) {
    throw new RuntimeException('The compatibility fixture requires a lettered Incident prefix.');
}
try {
    SeriesNamespace::assertAvailable($DB, array_replace($current, ['prefix' => $caseVariant]),
        $current, 'start_new_series', true);
    throw new LogicException('A case-only namespace collision was accepted.');
} catch (InvalidArgumentException $error) {
    check(str_contains($error->getMessage(), 'distinct prefix') || str_contains($error->getMessage(), 'overlaps an issued reference'),
        'Case-only prefix changes fail under the reference collation');
}
