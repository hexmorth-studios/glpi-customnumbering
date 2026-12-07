<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\ConfigurationStore;
use GlpiPlugin\Customnumbering\OperationJournal;
use GlpiPlugin\Customnumbering\ReferenceAllocator;
use GlpiPlugin\Customnumbering\SeriesStatistics;
use GlpiPlugin\Customnumbering\StorageSchema as Schema;
use GlpiPlugin\Customnumbering\TicketColumnLabel;

if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M2') !== 'ALLOW_SCRATCH_WRITES') {
    exit(1);
}

$root = '/var/www/glpi';
require $root . '/vendor/autoload.php';
$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

$database = $DB->doQuery('SELECT DATABASE()')->fetch_row()[0];
if (!in_array($database, [
    'glpi_customnumbering_scratch_m2_beta', 'glpi_customnumbering_scratch_m2_fresh',
    'glpi_customnumbering_scratch_m2_restore', 'glpi_customnumbering_scratch_m2_fresh_retest',
], true) || !in_array($DB->dbhost, ['db', 'db:3306'], true) || getenv('GLPI_DB_NAME') !== $database) {
    throw new RuntimeException('Unexpected M2 scratch database.');
}

function check(bool $value, string $message): void
{
    if (!$value) {
        throw new RuntimeException($message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

function rows(string $table, string $order = 'id'): array
{
    global $DB;
    return iterator_to_array($DB->request(['FROM' => $table, 'ORDER' => [$order]]), false);
}

function betaSnapshot(): array
{
    global $DB;
    $result = [];
    foreach ([
        'configs' => ['id', 'record_type', 'prefix', 'digits', 'start_number', 'min_glpi_id', 'is_enabled'],
        'sequences' => ['id', 'record_type', 'next_number'],
        'references' => ['id', 'itemtype', 'items_id', 'record_type', 'reference', 'sequence_number', 'date_creation', 'date_mod'],
    ] as $table => $columns) {
        $result[$table] = iterator_to_array($DB->request([
            'SELECT' => $columns, 'FROM' => 'glpi_plugin_customnumbering_' . $table, 'ORDER' => ['id'],
        ]), false);
    }
    $result['labels'] = Config::getConfigurationValues('plugin:customnumbering', [
        'ticket_column_label', 'change_column_label', 'problem_column_label',
    ]);
    ksort($result['labels']);
    foreach (['glpi_tickets', 'glpi_changes', 'glpi_problems'] as $table) {
        $result[$table] = iterator_to_array($DB->request([
            'SELECT' => ['id', 'name', 'date_creation', 'date_mod'], 'FROM' => $table, 'ORDER' => ['id'],
        ]), false);
    }
    return $result;
}

$mode = $argv[1] ?? '';
if (is_file($root . '/plugins/customnumbering/src/StorageSchema.php')) {
    foreach (['StorageSchema', 'SeriesStatistics', 'OperationJournal', 'ReferenceFormatter'] as $class) {
        require_once $root . '/plugins/customnumbering/src/' . $class . '.php';
    }
}
if ($mode === 'seed-beta') {
    check(PLUGIN_CUSTOMNUMBERING_VERSION === '0.1.1-beta.1', 'Published beta loaded');
    foreach ([
        ['incident', 'Ticket', 'glpi_tickets', 101, 18, 9007199254740993],
        ['request', 'Ticket', 'glpi_tickets', 102, 6, 19],
        ['change', 'Change', 'glpi_changes', 103, 6, 32],
        ['problem', 'Problem', 'glpi_problems', 104, 2, 99],
    ] as [$type, $itemtype, $table, $id, $digits, $start]) {
        $item = ['id' => $id, 'name' => 'M2 fixture ' . $type, 'date_creation' => '2024-02-19 04:01:00'];
        if ($itemtype === 'Ticket') {
            $item['type'] = $type === 'incident' ? 1 : 2;
        }
        check($DB->insert($table, $item), 'Created synthetic native ' . $type);
        ConfigurationStore::save($DB, $type, strtoupper($type) . '-', (string) $digits, (string) $start, true, (string) $id);
        check(ReferenceAllocator::allocate($DB, $type, $itemtype, $id) !== null, 'Published beta issued ' . $type);
    }
    ConfigurationStore::save($DB, 'request', 'REQUEST-', '6', '19', false, '102');
    check($DB->update('glpi_plugin_customnumbering_references', [
        'date_creation' => '2024-02-19 04:06:07', 'date_mod' => '2025-03-20 06:07:08',
    ], ['items_id' => 101]), 'Seeded non-default reference timestamps');
    Config::setConfigurationValues('plugin:customnumbering', [
        'ticket_column_label' => 'Ticket β #',
        'change_column_label' => 'Change Reference',
        'problem_column_label' => 'Problem Reference',
    ]);
    return;
}
if ($mode === 'snapshot') {
    echo json_encode(betaSnapshot(), JSON_THROW_ON_ERROR), PHP_EOL;
    return;
}
if ($mode === 'partial') {
    check(!Schema::isReady($DB), 'Interrupted migration is unavailable to writers');
    check($DB->tableExists(Schema::SERIES, false), 'Committed M2 DDL survived interruption');
    check(rows(Schema::SERIES) === [], 'No partially imported series were exposed');
    check(SeriesStatistics::current($DB, 'incident') === ['status' => 'unavailable'], 'Partial schema returns unavailable statistics');
    return;
}
check(Schema::isReady($DB), 'M2 migration journal is ready');

if ($mode === 'upgraded') {
    check(count(rows(Schema::SERIES)) === 4, 'Exactly four inaugural series');
    $legacy = rows(Schema::REFERENCES);
    check(count($legacy) === 4 && array_unique(array_column($legacy, 'series_id')) === [null], 'Original references retain nullable attribution');
    check(ReferenceAllocator::allocate($DB, 'incident', 'Ticket', 100) === null,
        'Migrated advanced threshold still rejects below-minimum native IDs');
    check(ReferenceAllocator::allocate($DB, 'incident', 'Ticket', 101) === 'INCIDENT-009007199254740993',
        'Existing legacy assignment is returned without changing it');
    foreach (Schema::TYPES as $type) {
        $stats = SeriesStatistics::current($DB, $type);
        check($stats['status'] === 'available' && $stats['issued'] === '1' && $stats['mode'] === Schema::ADVANCED
            && $stats['legacy_backfill_available'], 'Resolves migrated ' . $type . ' history and mode');
    }
    $incident = SeriesStatistics::current($DB, 'incident');
    check($incident['next_number'] === '9007199254740994'
        && $incident['next_reference'] === 'INCIDENT-009007199254740994'
        && $incident['remaining'] === '990992800745259006', 'Large decimal capacity is exact');
    $problem = SeriesStatistics::current($DB, 'problem');
    check($problem['exhausted'] && $problem['remaining'] === '0' && $problem['next_reference'] === null
        && $problem['next_number'] === null, 'Exhausted sentinel is excluded from next reference');
    check(TicketColumnLabel::currentFor('Ticket') === 'Ticket β #'
        && TicketColumnLabel::currentFor('Change') === 'Change Reference'
        && TicketColumnLabel::currentFor('Problem') === 'Problem Reference', 'Migrated labels resolve exactly');
    check(OperationJournal::operation($DB, '1') === null && OperationJournal::auditPage($DB) === [], 'Beta upgrade begins with empty operation and audit contracts');
    return;
}

if ($mode === 'fresh') {
    foreach (Schema::TYPES as $type) {
        $stats = SeriesStatistics::current($DB, $type);
        check($stats['status'] === 'available' && $stats['mode'] === Schema::NEW_ONLY && !$stats['enabled']
            && !$stats['legacy_backfill_available'] && $stats['issued'] === '0' && $stats['reserved'] === '0'
            && $stats['skipped'] === '0' && $stats['next_number'] === '1', 'Fresh ' . $type . ' defaults');
    }
    check(SeriesStatistics::current($DB, 'unknown') === ['status' => 'unavailable'], 'Unknown data returns unavailable');
    check(TicketColumnLabel::currentFor('Ticket') === TicketColumnLabel::DEFAULT_LABEL, 'Missing beta label retains fallback');
    return;
}

if ($mode === 'mode-edits') {
    ConfigurationStore::save($DB, 'change', 'CHG-', '6', '1', false, '95', 'include_existing');
    check(SeriesStatistics::current($DB, 'change')['mode'] === 'include_existing', 'Include existing is persisted before allocation');
    ConfigurationStore::save($DB, 'change', 'CHG-', '6', '1', false, '95', Schema::ADVANCED);
    $advanced = SeriesStatistics::current($DB, 'change');
    check($advanced['mode'] === Schema::ADVANCED && $advanced['revision'] === '3',
        'Changing the mode updates the active series and revision');
    try {
        ConfigurationStore::save($DB, 'incident', 'M2-', '6', '30', true, '150', 'include_existing');
        throw new LogicException('A locked series accepted a mode change.');
    } catch (RuntimeException $exception) {
        check($exception->getMessage() === 'Numbering mode is locked after allocation or reservation.',
            'An issued or reserved series cannot change mode');
    }
    return;
}

if ($mode === 'history') {
    if (!in_array($database, ['glpi_customnumbering_scratch_m2_fresh', 'glpi_customnumbering_scratch_m2_fresh_retest'], true)) {
        throw new RuntimeException('Operation fixtures belong in the fresh M2 database.');
    }
    $before = SeriesStatistics::current($DB, 'incident');
    ConfigurationStore::save($DB, 'incident', 'M2-', '6', '30', true, '150');
    $current = SeriesStatistics::current($DB, 'incident');
    check($current['series_id'] === $before['series_id'] && $current['revision'] === '2'
        && $current['next_number'] === '30', 'Beta form writer keeps series and revision in sync');
    check(ReferenceAllocator::allocate($DB, 'incident', 'Ticket', 205) === 'M2-000030',
        'Live writer uses the active series');
    $reference = $DB->request(['FROM' => Schema::REFERENCES, 'WHERE' => ['items_id' => 205]])->current();
    check((string) $reference['series_id'] === $current['series_id'], 'New reference has explicit series attribution');

    // Populate synthetic historical contract rows. No product historical action is invoked.
    $now = '2026-01-10 10:00:00';
    $op = [
        'id' => 7001, 'record_type' => 'incident', 'series_id' => $current['series_id'],
        'config_revision' => $current['revision'], 'actor_id' => 1, 'status' => 'running',
        'active_record_type' => 'incident', 'selection' => '{"from":201}',
        'upper_items_id' => 205, 'sealed_at' => $now, 'confirmed_at' => $now,
        'reserved_from' => 31, 'reserved_count' => 2, 'committed_ordinal' => 1,
    ];
    check($DB->insert(Schema::OPERATIONS, $op), 'Fixture operation stored');
    try {
        $DB->insert(Schema::OPERATIONS, array_replace($op, ['id' => 7002]));
        throw new LogicException('Duplicate active job was accepted.');
    } catch (\Glpi\Exception\Database\StatementException $exception) {
        check(str_contains($exception->getMessage(), 'uniq_active_type'), 'Database enforces one active confirmed operation per type');
    }
    foreach ([1 => 'skipped', 2 => 'pending'] as $ordinal => $status) {
        check($DB->insert(Schema::CANDIDATES, [
            'operation_id' => 7001, 'ordinal' => $ordinal, 'itemtype' => 'Ticket',
            'items_id' => 200 + $ordinal, 'status' => $status,
        ]), 'Synthetic candidate stored ' . $status);
    }
    check($DB->update(Schema::SEQUENCES, ['next_number' => 33], ['record_type' => 'incident']), 'Synthetic reservation moved the live counter');
    TicketColumnLabel::saveAll($DB, [
        'ticket_column_label' => 'M2 Ticket #',
        'change_column_label' => 'M2 Change #',
        'problem_column_label' => 'M2 Problem #',
    ], 1);
    check($DB->insert(Schema::AUDIT, [
        'actor_id' => 1, 'action' => 'historical_fixture', 'record_type' => 'incident',
        'operation_id' => 7001, 'reason' => 'synthetic fixture', 'outcome' => 'success', 'affected_count' => 1,
    ]), 'Synthetic operation audit event stored');
}

if ($mode === 'history' || $mode === 'verify-history') {
    $stats = SeriesStatistics::current($DB, 'incident');
    check($stats['issued'] === '1' && $stats['reserved'] === '1' && $stats['skipped'] === '1'
        && $stats['unclassified_consumed'] === '0' && $stats['next_number'] === '33'
        && $stats['remaining'] === '999967' && $stats['total'] === '999970', 'Issued, reserved, skipped, total and remaining reconcile');
    $op = OperationJournal::operation($DB, '7001');
    check($op['id'] === '7001' && $op['candidate_count'] === '2' && $op['committed_ordinal'] === '1'
        && $op['skipped'] === '1' && $op['selection'] === ['from' => 201], 'Operation contract exposes stable ID, selection and committed progress');
    $audit = OperationJournal::auditPage($DB);
    check(count($audit) === 2 && $audit[0]['operation_id'] === '7001'
        && $audit[0]['affected_count'] === '1' && $audit[1]['value_after']['ticket_column_label'] === 'M2 Ticket #'
        && count(OperationJournal::auditPage($DB, $audit[0]['id'])) === 1, 'Audit contract retains operation ID and supports a stable cursor');
    check(TicketColumnLabel::currentFor('Ticket') === 'M2 Ticket #', 'Updated label resolves from plugin-owned settings');
    return;
}

throw new RuntimeException('Unknown M2 test phase.');
