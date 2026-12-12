<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\AdminAccess;
use GlpiPlugin\Customnumbering\HistoricalNumbering;
use GlpiPlugin\Customnumbering\HistoricalWorker;
use GlpiPlugin\Customnumbering\OperationJournal;
use GlpiPlugin\Customnumbering\SeriesOperation;
use GlpiPlugin\Customnumbering\StorageSchema as Storage;

$root = getenv('GLPI_CUSTOMNUMBERING_M6A_ROOT');
if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M6A') !== 'ALLOW_SOCKET_FIXTURE'
    || !$root || !is_file($root . '/vendor/autoload.php')) {
    throw new RuntimeException('Use a disposable GLPI installation with a private MariaDB socket.');
}
require $root . '/vendor/autoload.php';
(new \Glpi\Kernel\Kernel())->boot();
[$database, $socketOnly] = $DB->doQuery('SELECT DATABASE(), @@skip_networking')->fetch_row();
if (!in_array($database, ['cn_m6a_transition', 'cn_m6a_fresh'], true)
    || (int) $socketOnly !== 1 || $DB->dbhost !== 'localhost'
    || !Plugin::isPluginActive('customnumbering')) {
    throw new RuntimeException('Unexpected M6-A fixture database.');
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

$admin = $DB->request(['SELECT' => ['id'], 'FROM' => User::getTable(),
    'WHERE' => ['name' => 'glpi']])->current();
$assignment = $DB->request(['SELECT' => ['profiles_id'], 'FROM' => Profile_User::getTable(),
    'WHERE' => ['users_id' => $admin['id'] ?? 0, 'entities_id' => 0, 'is_recursive' => 1]])->current();
if ($assignment === null || $DB->request(['FROM' => Storage::OPERATIONS,
    'WHERE' => ['NOT' => ['active_record_type' => null]], 'LIMIT' => 1])->current() !== null) {
    throw new RuntimeException('This test requires the native fixture administrator and an idle job queue.');
}

$actor = (int) $admin['id'];
$profile = (int) $assignment['profiles_id'];
$_SESSION['glpiID'] = $actor;
$_SESSION['glpiactiveprofile'] = [
    'id' => $profile, 'interface' => 'central', Config::$rightname => UPDATE,
    AdminAccess::MANAGE_SERIES => UPDATE, AdminAccess::HISTORICAL => UPDATE,
    AdminAccess::OPERATIONS => READ, AdminAccess::AUDIT => READ,
];

$DB->beginTransaction();
try {
    check(AdminAccess::canManageSeries($DB, true) && AdminAccess::canRunHistorical($DB, true)
        && AdminAccess::allowed('audit'), 'An eligible recursive root administrator retains access');

    $current = SeriesOperation::current($DB, 'incident');
    $DB->update(Storage::CONFIGS, ['is_enabled' => 1], ['id' => $current['id']]);
    $DB->update(Storage::SEQUENCES, ['next_number' => 2], ['id' => $current['sequence_id']]);
    $DB->insert(Ticket::getTable(), ['name' => 'M6-A private candidate', 'entities_id' => 0, 'type' => Ticket::INCIDENT_TYPE]);
    $ticket = (int) $DB->insertId();
    $DB->insert(Storage::OPERATIONS, [
        'record_type' => 'incident', 'active_record_type' => 'incident', 'status' => 'pending',
        'series_id' => $current['active_series_id'], 'config_revision' => $current['config_revision'],
        'actor_id' => $actor, 'upper_items_id' => $ticket, 'sealed_at' => date('Y-m-d H:i:s'),
        'confirmed_at' => date('Y-m-d H:i:s'), 'reserved_from' => 1, 'reserved_count' => 1,
        'selection' => json_encode(['kind' => HistoricalNumbering::KIND, 'profile' => $profile,
            'settings' => HistoricalNumbering::settings($current)], JSON_THROW_ON_ERROR),
    ]);
    $job = (string) $DB->insertId();
    $DB->insert(Storage::CANDIDATES, ['operation_id' => $job, 'ordinal' => 1, 'itemtype' => Ticket::class, 'items_id' => $ticket]);

    $DB->doQuery('UPDATE glpi_users SET end_date = NOW() - INTERVAL 1 DAY WHERE id = ' . $actor);
    $processed = HistoricalWorker::runOneBatch($DB);
    $operation = OperationJournal::operation($DB, $job);
    $event = $DB->request(['FROM' => Storage::AUDIT, 'WHERE' => ['operation_id' => $job, 'action' => 'historical_paused']])->current();
    check($processed === 0 && $operation['status'] === 'paused' && $operation['failure_code'] === 'approval_revoked'
        && $operation['committed_ordinal'] === '0' && $operation['assigned'] === '0'
        && ($event['failure_code'] ?? null) === 'approval_revoked'
        && $DB->request(['FROM' => Storage::REFERENCES, 'WHERE' => ['itemtype' => Ticket::class, 'items_id' => $ticket]])->current() === null,
        'Account expiry pauses the historical job before it assigns a reference or advances its cursor');
    check(!AdminAccess::canManageSeries($DB, true) && !AdminAccess::canRunHistorical($DB, true)
        && !AdminAccess::allowed('operations') && !AdminAccess::allowed('audit'),
        'An expired account loses protected routes even if its session still contains the grants');

    $DB->doQuery('UPDATE glpi_users SET end_date = NULL, begin_date = NOW() + INTERVAL 1 DAY WHERE id = ' . $actor);
    check(!AdminAccess::historicalGrant($DB, $actor, $profile, true)
        && !AdminAccess::canManageSeries($DB, true) && !AdminAccess::allowed('operations'),
        'An account with a future start date loses the same access');
    $DB->doQuery('UPDATE glpi_users SET begin_date = NOW() - INTERVAL 1 DAY, end_date = NOW() + INTERVAL 1 DAY WHERE id = ' . $actor);
    check(AdminAccess::canManageSeries($DB, true) && AdminAccess::canRunHistorical($DB, true)
        && AdminAccess::allowed('audit'), 'A currently valid account with both dates retains access');
} finally {
    $DB->rollBack();
}
