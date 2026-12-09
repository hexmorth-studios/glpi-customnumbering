<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\StorageSchema as S;
use GlpiPlugin\Customnumbering\TicketColumnLabel;

if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M4') !== 'ALLOW_COPY') {
    exit(1);
}
require '/var/www/glpi/vendor/autoload.php';
(new \Glpi\Kernel\Kernel())->boot();
if ($DB->doQuery('SELECT DATABASE()')->fetch_row()[0] !== 'glpi_customnumbering_scratch_m4_copy'
    || !in_array($DB->dbhost, ['db', 'db:3306'], true) || !Plugin::isPluginActive('customnumbering')) {
    throw new RuntimeException('Unexpected sorting fixture database.');
}
S::requireReady($DB);

$user = $DB->request(['FROM' => User::getTable(), 'WHERE' => ['name' => 'cnm3-admin']])->current();
if ($user === null) {
    throw new RuntimeException('Missing sorting fixture account.');
}
$scenario = $argv[1] ?? '';
if ($scenario === 'native_columns' || $scenario === 'combined_columns' || $scenario === 'reference_only') {
    $columns = match ($scenario) {
        'native_columns' => [2, 1],
        'combined_columns' => [2, 1, 950001],
        'reference_only' => [950001],
    };
    foreach (['Ticket', 'Change', 'Problem'] as $itemtype) {
        $scope = ['users_id' => $user['id'], 'itemtype' => $itemtype, 'interface' => 'central'];
        if (!$DB->delete(DisplayPreference::getTable(), $scope)) {
            throw new RuntimeException('Unable to clear the scratch display preferences.');
        }
        foreach ($columns as $rank => $column) {
            if (!$DB->insert(DisplayPreference::getTable(), $scope + ['num' => $column, 'rank' => $rank + 1])) {
                throw new RuntimeException('Unable to stage the scratch display preferences.');
            }
        }
    }
    exit;
}

if ($scenario !== 'seed') {
    throw new RuntimeException('Unknown sorting fixture scenario.');
}

$marker = 'CN-M4-001 Sort fixture';
$labels = [
    'ticket_column_label' => 'Service & desk - Reference',
    'change_column_label' => 'Change reference',
    'problem_column_label' => 'Problem reference',
];

$rows = [];
$series = [];
foreach ($DB->request(['FROM' => S::CONFIGS]) as $config) {
    $series[$config['record_type']] = $config['active_series_id'];
}
$DB->beginTransaction();
try {
    // Sequence values and prefixes are deliberately out of native ID order.
    $suffixes = ['Z-0002', 'A-2', null, 'M-003', 'A-001', 'A-10', 'Z-01', null,
        'A-02', 'M-01', 'A-9', 'Z-1', 'A-21', 'M-11', 'A-3'];
    foreach (['Ticket' => Ticket::getTable(), 'Change' => Change::getTable(), 'Problem' => Problem::getTable()] as $class => $table) {
        foreach ($suffixes as $position => $suffix) {
            $recordType = match ($class) {
                'Ticket' => $position % 2 === 0 ? 'incident' : 'request',
                'Change' => 'change',
                'Problem' => 'problem',
            };
            $item = ['name' => "$marker $class $position", 'entities_id' => 0];
            if ($class === 'Ticket') {
                $item['type'] = $recordType === 'incident' ? Ticket::INCIDENT_TYPE : Ticket::DEMAND_TYPE;
            }
            if (!$DB->insert($table, $item)) {
                throw new RuntimeException('Unable to seed a scratch native item.');
            }
            $itemId = $DB->insertId();
            $reference = $suffix === null ? null : strtoupper(substr($class, 0, 1)) . 'R2-' . $suffix;
            if ($reference !== null && !$DB->insert(S::REFERENCES, [
                'itemtype' => $class, 'items_id' => $itemId, 'record_type' => $recordType,
                'series_id' => $series[$recordType], 'sequence_number' => $position + 1,
                'reference' => $reference,
            ])) {
                throw new RuntimeException('Unable to seed a scratch reference.');
            }
            $rows[$class][] = ['id' => $itemId, 'reference' => $reference, 'type' => $recordType];
        }
    }
    TicketColumnLabel::saveAll($DB, $labels, (int) $user['id']);
    $DB->commit();
} catch (Throwable $exception) {
    $DB->rollBack();
    throw $exception;
}
echo json_encode(['marker' => $marker, 'labels' => array_values($labels), 'rows' => $rows], JSON_THROW_ON_ERROR), PHP_EOL;
