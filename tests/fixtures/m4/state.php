<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\AdminAccess;
use GlpiPlugin\Customnumbering\SeriesIntent;
use GlpiPlugin\Customnumbering\StorageSchema as S;

if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M4') !== 'ALLOW_COPY') {
    exit(1);
}
require '/var/www/glpi/vendor/autoload.php';
(new \Glpi\Kernel\Kernel())->boot();
if ($DB->doQuery('SELECT DATABASE()')->fetch_row()[0] !== 'glpi_customnumbering_scratch_m4_copy'
    || !in_array($DB->dbhost, ['db', 'db:3306'], true) || !Plugin::isPluginActive('customnumbering')) {
    throw new RuntimeException('Unexpected M4 fixture database.');
}

$action = $argv[1] ?? '';
$rows = static fn ($table, $where = []) => iterator_to_array($DB->request([
    'FROM' => $table, 'WHERE' => $where, 'ORDER' => ['id'],
]), false);

if ($action === 'snapshot') {
    $snapshot = [];
    foreach ([S::CONFIGS, S::SEQUENCES, S::SERIES, S::REFERENCES, S::OPERATIONS, S::CANDIDATES, S::RESET_MAPPINGS] as $table) {
        $snapshot[str_replace(S::PREFIX, '', $table)] = $rows($table);
    }
    foreach (['glpi_tickets', 'glpi_changes', 'glpi_problems', 'glpi_tickettemplates'] as $table) {
        $snapshot[$table] = array_map(static fn ($row) => array_intersect_key($row, array_flip(['id', 'is_deleted', 'type'])), $rows($table));
    }
    $snapshot['success'] = $rows(S::AUDIT, [
        'action' => ['reset_numbering', 'start_new_series'], 'outcome' => 'success',
    ]);
    echo json_encode($snapshot, JSON_THROW_ON_ERROR), PHP_EOL;
    return;
}

if (in_array($action, ['revoke', 'restore'], true)) {
    $account = $rows(User::getTable(), ['name' => 'cnm3-admin'])[0];
    if (!$DB->update(ProfileRight::getTable(), ['rights' => $action === 'revoke' ? 0 : UPDATE],
        ['profiles_id' => $account['profiles_id'], 'name' => AdminAccess::MANAGE_SERIES])) {
        throw new RuntimeException('Fixture grant update failed.');
    }
    return;
}

if ($action === 'close_fixture_job') {
    $job = $rows(S::OPERATIONS, ['id' => 8100, 'record_type' => 'request', 'status' => 'running'])[0] ?? null;
    if ($job === null || !$DB->update(S::OPERATIONS,
        ['status' => 'cancelled', 'active_record_type' => null], ['id' => $job['id']])) {
        throw new RuntimeException('The synthetic historical job could not be closed.');
    }
    return;
}

$triggers = [
    'fail_sequence' => ['BEFORE UPDATE', S::SEQUENCES],
    'fail_audit' => ['BEFORE INSERT', S::AUDIT],
    'fail_mapping' => ['BEFORE INSERT', S::RESET_MAPPINGS],
];
if (isset($triggers[$action])) {
    [$event, $table] = $triggers[$action];
    $DB->doQuery("CREATE TRIGGER cn_m4_failure $event ON $table FOR EACH ROW"
        . " SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic M4 rollback check'");
    return;
}
if ($action === 'remove_failure') {
    $DB->doQuery('DROP TRIGGER cn_m4_failure');
    return;
}

if ($action === 'seed_mapping_pages') {
    for ($i = 0; $i < 105; ++$i) {
        if (!$DB->insert(Ticket::getTable(), [
            'name' => 'M4-R1 synthetic mapping page', 'entities_id' => 0, 'type' => Ticket::INCIDENT_TYPE,
        ])) {
            throw new RuntimeException('Fixture mapping page seed failed.');
        }
    }
    return;
}

if ($action === 'create_template') {
    $template = new TicketTemplate();
    $id = $template->add(['name' => 'M4-R1 synthetic template', 'entities_id' => 0]);
    if (!$id) {
        throw new RuntimeException('Synthetic ITIL template was not created.');
    }
    echo json_encode(['id' => $id], JSON_THROW_ON_ERROR), PHP_EOL;
    return;
}

if ($action === 'create_incident') {
    $ticket = new Ticket();
    $id = $ticket->add(['name' => 'M4-R1 synthetic incident', 'content' => 'Fixture only',
        'entities_id' => 0, 'type' => Ticket::INCIDENT_TYPE]);
    if (!$id) {
        throw new RuntimeException('Synthetic native record was not created.');
    }
    echo json_encode(['id' => $id], JSON_THROW_ON_ERROR), PHP_EOL;
    return;
}

if ($action === 'reclassify_incident') {
    $id = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $ticket = $rows(Ticket::getTable(), ['id' => $id, 'name' => 'M4-R1 synthetic incident', 'is_deleted' => 0]);
    if ($ticket === [] || !$DB->update(Ticket::getTable(), ['type' => Ticket::DEMAND_TYPE], ['id' => $id])) {
        throw new RuntimeException('Synthetic native record was not reclassified.');
    }
    return;
}

if ($action === 'mark_deleted') {
    $id = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $ticket = $rows(Ticket::getTable(), ['id' => $id, 'name' => 'M4-R1 synthetic incident']);
    if ($ticket === [] || !$DB->update(Ticket::getTable(), ['is_deleted' => 1], ['id' => $id])) {
        throw new RuntimeException('Synthetic native record was not marked deleted.');
    }
    return;
}

if ($action === 'pause_mapping') {
    $DB->doQuery('CREATE TRIGGER cn_m4_failure BEFORE INSERT ON ' . S::RESET_MAPPINGS
        . " FOR EACH ROW BEGIN IF GET_LOCK('cn_m4_r1_gate', 20) = 1 THEN DO RELEASE_LOCK('cn_m4_r1_gate'); END IF; END");
    return;
}

if ($action === 'hold_gate') {
    if ((int) $DB->doQuery("SELECT GET_LOCK('cn_m4_r1_gate', 5)")->fetch_row()[0] !== 1) {
        throw new RuntimeException('Could not hold the reset fixture gate.');
    }
    echo json_encode(['ready' => true, 'reference' => null], JSON_THROW_ON_ERROR), PHP_EOL;
    $release = trim((string) fgets(STDIN));
    $DB->doQuery("SELECT RELEASE_LOCK('cn_m4_r1_gate')");
    if ($release !== 'commit') {
        throw new RuntimeException('Missing harness release signal.');
    }
    return;
}

if (in_array($action, ['mapping_wait', 'interrupt_mapping', 'ticket_wait'], true)) {
    foreach ($DB->doQuery('SHOW FULL PROCESSLIST') as $row) {
        $query = $row['Info'] ?? '';
        if ($row['db'] !== 'glpi_customnumbering_scratch_m4_copy') {
            continue;
        }
        if ($action === 'ticket_wait' && str_starts_with($query, 'INSERT INTO `glpi_tickets`')) {
            echo "1\n";
            return;
        }
        if (strcasecmp($row['State'] ?? '', 'user lock') === 0
            && (str_contains($query, 'cn_m4_r1_gate') || str_contains($query, S::RESET_MAPPINGS))) {
            if ($action === 'interrupt_mapping') {
                $DB->doQuery('KILL CONNECTION ' . (int) $row['Id']);
            }
            echo "1\n";
            return;
        }
    }
    echo "0\n";
    return;
}

if ($action === 'expire') {
    $sessionId = trim(stream_get_contents(STDIN));
    if (GLPI_SESSION_DIR !== '/tmp/cn-m4-copy/var/_sessions' || !preg_match('/\A[a-zA-Z0-9,-]+\z/', $sessionId)) {
        throw new RuntimeException('Unexpected temporary session path or identifier.');
    }
    session_save_path(GLPI_SESSION_DIR);
    session_id($sessionId);
    session_start();
    if (!isset($_SESSION[SeriesIntent::KEY])) {
        throw new RuntimeException('No fixture intent to expire.');
    }
    $_SESSION[SeriesIntent::KEY]['expires'] = time();
    session_write_close();
    return;
}

throw new RuntimeException('Unknown M4 fixture action.');
