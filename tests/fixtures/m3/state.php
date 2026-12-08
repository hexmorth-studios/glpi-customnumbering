<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\AdminAccess;
use GlpiPlugin\Customnumbering\ConfigurationStore;
use GlpiPlugin\Customnumbering\OperationJournal;
use GlpiPlugin\Customnumbering\ReferenceAllocator;
use GlpiPlugin\Customnumbering\StorageSchema;

if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M3') !== 'ALLOW_FIXTURE') {
    exit(1);
}
require '/var/www/glpi/vendor/autoload.php';
$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();
if ($DB->doQuery('SELECT DATABASE()')->fetch_row()[0] !== 'glpi_customnumbering_scratch_m3'
    || !in_array($DB->dbhost, ['db', 'db:3306'], true) || !Plugin::isPluginActive('customnumbering')) {
    throw new RuntimeException('Unexpected M3 fixture.');
}

$action = $argv[1] ?? '';
if ($action === 'users') {
    $passwords = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $super = new Profile();
    if (!$super->getFromDBByCrit(['name' => 'Super-Admin'])) {
        throw new RuntimeException('No native administrator profile.');
    }
    foreach (['admin', 'audit', 'operator', 'restricted', 'scoped', 'config'] as $role) {
        $profileId = $role === 'admin' ? $super->getID()
            : (new Profile())->add(['name' => 'CN M3 ' . $role, 'interface' => 'central']);
        $rights = match ($role) {
            'audit', 'scoped' => [AdminAccess::AUDIT => READ],
            'operator' => [AdminAccess::OPERATIONS => READ],
            'config' => [Config::$rightname => UPDATE],
            default => [],
        };
        ProfileRight::updateProfileRights($profileId, $rights);
        $id = (new User())->add([
            'name' => 'cnm3-' . $role, 'password' => $passwords[$role], 'password2' => $passwords[$role],
        ]);
        if (!$id || !(new Profile_User())->add([
            'users_id' => $id, 'profiles_id' => $profileId, 'entities_id' => 0, 'is_recursive' => (int) ($role !== 'scoped'),
        ])) {
            throw new RuntimeException('Could not establish fixture profile.');
        }
        (new User())->update(['id' => $id, 'profiles_id' => $profileId]);
    }
    echo "Fixture users ready.\n";
    return;
}

if (in_array($action, ['snapshot', 'protected'], true)) {
    $snapshot = [];
    $tables = $action === 'protected' ? [StorageSchema::SEQUENCES, StorageSchema::REFERENCES]
        : [StorageSchema::CONFIGS, StorageSchema::SEQUENCES, StorageSchema::REFERENCES, StorageSchema::SERIES];
    foreach ($tables as $table) {
        $snapshot[] = iterator_to_array($DB->request(['FROM' => $table, 'ORDER' => ['id']]), false);
    }
    echo hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)), PHP_EOL;
    return;
}

if ($action === 'records') {
    foreach ([
        ['incident', Ticket::class, 'V3I-', '6', '25', StorageSchema::NEW_ONLY, 1],
        ['request', Ticket::class, 'V3R-', '6', '8', 'include_existing', 2],
        ['change', Change::class, 'V3C-', '6', '10', StorageSchema::ADVANCED, null],
        ['problem', Problem::class, 'V3P-', '1', '9', StorageSchema::NEW_ONLY, null],
    ] as [$type, $class, $prefix, $width, $start, $mode, $ticketType]) {
        ConfigurationStore::save($DB, $type, $prefix, $width, $start, false, '1', $mode);
        $item = new $class();
        $input = ['name' => 'M3 test ' . $type, 'content' => 'Synthetic M3 fixture', 'entities_id' => 0];
        if ($ticketType !== null) {
            $input['type'] = $ticketType;
        }
        $unnumbered = $item->add(array_replace($input, ['name' => 'Unnumbered M3 ' . $type]));
        if (!$unnumbered) {
            throw new RuntimeException('Fixture native record could not be created.');
        }
        ConfigurationStore::save($DB, $type, $prefix, $width, $start, true, '1', $mode);
        $item = new $class();
        $numbered = $item->add($input);
        $reference = \GlpiPlugin\Customnumbering\TicketHeadingReference::findReference($DB, (int) $numbered, $class);
        if (!$numbered || $reference === null) {
            throw new RuntimeException('Native creation did not allocate a reference.');
        }
        echo "$type $numbered $unnumbered $reference\n";
    }
    $request = $DB->request(['FROM' => StorageSchema::CONFIGS, 'WHERE' => ['record_type' => 'request']])->current();
    $now = '2026-01-10 10:00:00';
    $DB->insert(StorageSchema::OPERATIONS, [
        'id' => 8100, 'record_type' => 'request', 'series_id' => $request['active_series_id'],
        'config_revision' => $request['config_revision'], 'actor_id' => 1, 'status' => 'running',
        'active_record_type' => 'request', 'selection' => '{"synthetic":true}', 'upper_items_id' => 100,
        'sealed_at' => $now, 'confirmed_at' => $now, 'reserved_from' => 9, 'reserved_count' => 2, 'committed_ordinal' => 1,
    ]);
    foreach ([1 => 'skipped', 2 => 'pending'] as $ordinal => $status) {
        $DB->insert(StorageSchema::CANDIDATES, [
            'operation_id' => 8100, 'ordinal' => $ordinal, 'itemtype' => 'Ticket', 'items_id' => 90 + $ordinal,
            'status' => $status,
        ]);
    }
    $DB->update(StorageSchema::SEQUENCES, ['next_number' => 11], ['record_type' => 'request']);
    return;
}

if (in_array($action, ['unavailable', 'restore'], true)) {
    $DB->update(StorageSchema::SERIES, [
        'retired_at' => $action === 'unavailable' ? '2026-01-10 10:00:00' : null,
    ], ['inaugural_type' => 'change']);
    return;
}

if ($action === 'manifest') {
    foreach (['incident' => Ticket::class, 'request' => Ticket::class, 'change' => Change::class, 'problem' => Problem::class] as $type => $class) {
        $assigned = $DB->request(['FROM' => StorageSchema::REFERENCES, 'WHERE' => ['record_type' => $type]])->current();
        $plain = $DB->request(['FROM' => $class::getTable(), 'WHERE' => ['name' => 'Unnumbered M3 ' . $type]])->current();
        echo $type, ' ', $assigned['items_id'], ' ', $plain['id'], ' ', $assigned['reference'], PHP_EOL;
    }
    return;
}

if ($action === 'audit') {
    $reason = 'M3 synthetic pagination & <example>';
    $count = count($DB->request(['FROM' => StorageSchema::AUDIT, 'WHERE' => ['reason' => $reason]]));
    if ($count === 53) {
        return;
    }
    if ($count !== 0) {
        throw new RuntimeException('Unexpected pagination fixture state.');
    }
    $user = new User();
    $user->getFromDBbyName('cnm3-admin');
    for ($i = 1; $i <= 53; $i++) {
        $DB->insert(StorageSchema::AUDIT, [
            'actor_id' => $user->getID(), 'action' => 'update_configuration', 'record_type' => 'change',
            'outcome' => 'success', 'reason' => $reason,
            'value_before' => '{"prefix":"BEFORE-"}', 'value_after' => '{"prefix":"AFTER-"}', 'affected_count' => 1,
        ]);
    }
    return;
}

if ($action === 'audit-timezones') {
    $zone = new DateTimeZone('America/Los_Angeles');
    $cases = [
        '2026-03-08' => ['2026-03-08 07:59:59', '2026-03-08 08:00:00', '2026-03-09 06:59:59', '2026-03-09 07:00:00'],
        '2026-11-01' => ['2026-11-01 06:59:59', '2026-11-01 08:30:00', '2026-11-01 09:30:00', '2026-11-02 08:00:00'],
    ];
    $originalZone = date_default_timezone_get();
    $DB->beginTransaction();
    try {
        $DB->setTimezone('UTC');
        foreach ($cases as $times) {
            foreach ($times as $time) {
                if (!$DB->insert(StorageSchema::AUDIT, [
                    'actor_id' => 1, 'action' => 'm_timezone_test', 'outcome' => 'success', 'date_creation' => $time,
                ])) {
                    throw new RuntimeException('Could not prepare audit timezone dates.');
                }
            }
        }
        $DB->setTimezone($zone->getName());
        foreach ($cases as $day => $times) {
            $events = OperationJournal::auditPage($DB, filters: ['from' => $day, 'through' => $day, 'action' => 'm_timezone_test'], zone: $zone);
            $expected = array_map(static fn ($time) => str_replace(' ', 'T', $time) . 'Z', [$times[2], $times[1]]);
            if (array_column($events, 'date_creation') !== $expected) {
                throw new RuntimeException('Audit filter did not preserve the UTC instants within ' . $day);
            }
        }
        echo "Both DST transition dates preserve exact UTC instants.\n";
    } finally {
        $DB->rollBack();
        $DB->setTimezone($originalZone);
    }
    return;
}

throw new RuntimeException('Unknown M3 fixture action.');
