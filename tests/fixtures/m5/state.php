<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\AdminAccess;
use GlpiPlugin\Customnumbering\HistoricalWorker;
use GlpiPlugin\Customnumbering\NativeNumberingRecords;
use GlpiPlugin\Customnumbering\OperationJournal;
use GlpiPlugin\Customnumbering\ReferenceAllocator;
use GlpiPlugin\Customnumbering\SeriesOperation;
use GlpiPlugin\Customnumbering\StorageSchema as S;

if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M5') !== 'ALLOW_COPY') {
    exit(1);
}
require '/var/www/glpi/vendor/autoload.php';
(new \Glpi\Kernel\Kernel())->boot();
if ($DB->doQuery('SELECT DATABASE()')->fetch_row()[0] !== 'glpi_customnumbering_scratch_m4_copy'
    || !in_array($DB->dbhost, ['db', 'db:3306'], true) || !Plugin::isPluginActive('customnumbering')) {
    throw new RuntimeException('Unexpected M5 fixture database.');
}

$action = $argv[1] ?? '';
$rows = static fn ($table, $where = []) => iterator_to_array($DB->request([
    'FROM' => $table, 'WHERE' => $where, 'ORDER' => ['id'],
]), false);

if ($action === 'snapshot') {
    $result = [];
    foreach ([S::CONFIGS, S::SEQUENCES, S::SERIES, S::REFERENCES, S::OPERATIONS, S::CANDIDATES, S::RESET_MAPPINGS, S::AUDIT] as $table) {
        $result[str_replace(S::PREFIX, '', $table)] = $rows($table);
    }
    foreach (['glpi_tickets', 'glpi_changes', 'glpi_problems'] as $table) {
        $result[$table] = array_map(static fn ($row) => array_intersect_key($row, array_flip(['id', 'type', 'is_deleted'])), $rows($table));
    }
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
    return;
}

$add = static function (string $type, bool $deleted = false) use ($DB): int {
    [$class, $ticketType] = NativeNumberingRecords::nativeType($type);
    $values = ['name' => 'M5 synthetic historical fixture', 'entities_id' => 0, 'is_deleted' => (int) $deleted];
    if ($ticketType !== null) {
        $values['type'] = $ticketType;
    }
    if (!$DB->insert($class::getTable(), $values)) {
        throw new RuntimeException('Could not seed a native fixture record.');
    }
    return (int) $DB->insertId();
};

if ($action === 'seed') {
    $task = new CronTask();
    if (!$task->getFromDBbyName(HistoricalWorker::class, HistoricalWorker::ACTION)
        || !$task->update(['id' => $task->getID(), 'mode' => CronTask::MODE_EXTERNAL, 'state' => CronTask::STATE_WAITING])) {
        throw new RuntimeException('Native automatic action registration is missing.');
    }
    $manifest = [];
    foreach (S::TYPES as $index => $type) {
        $current = SeriesOperation::current($DB, $type);
        // Fixture setup alone replaces its configuration and moves to a distinct series.
        $DB->beginTransaction();
        try {
            SeriesOperation::replace($DB, $current, [
                'record_type' => $type, 'prefix' => ['M5I-', 'M5R-', 'M5C-', 'M5P-'][$index],
                'digits' => $type === 'problem' ? 1 : 6, 'start_number' => $type === 'problem' ? 9 : 1,
                'min_glpi_id' => 1, 'is_enabled' => 1, 'numbering_mode' => 'include_existing',
            ], $type === 'problem' ? 9 : 1);
            $DB->commit();
        } catch (Throwable $error) {
            $DB->rollBack();
            throw $error;
        }
        for ($n = 0; $n < ($type === 'incident' ? 230 : 4); ++$n) {
            $manifest[$type][] = $add($type);
        }
        $add($type, true);
        if ($type !== 'problem') {
            [$class] = NativeNumberingRecords::nativeType($type);
            ReferenceAllocator::allocate($DB, $type, $class, $manifest[$type][1]);
        }
    }
    $template = new TicketTemplate();
    if (!$template->add(['name' => 'M5 synthetic template', 'entities_id' => 0])) {
        throw new RuntimeException('Could not seed a native ITIL template.');
    }
    echo json_encode($manifest, JSON_THROW_ON_ERROR), PHP_EOL;
    return;
}

if ($action === 'legacy_problem') {
    $current = SeriesOperation::current($DB, 'problem');
    $DB->beginTransaction();
    try {
        $updated = SeriesOperation::replace($DB, $current, [
            'record_type' => 'problem', 'prefix' => 'M5LEG-', 'digits' => 5, 'start_number' => 1,
            'min_glpi_id' => (int) $argv[2], 'is_enabled' => 1, 'numbering_mode' => S::ADVANCED,
        ], 1);
        $DB->update(S::SERIES, ['legacy_backfill_available' => 1], ['id' => $updated['active_series_id']]);
        $DB->commit();
    } catch (Throwable $error) {
        $DB->rollBack();
        throw $error;
    }
    return;
}

if ($action === 'create') {
    echo $add($argv[2]), PHP_EOL;
    return;
}
if ($action === 'live') {
    echo ReferenceAllocator::allocate($DB, 'incident', Ticket::class, (int) $argv[2]), PHP_EOL;
    return;
}
if ($action === 'exclude') {
    $id = (int) $argv[2];
    if (!$DB->update(Ticket::getTable(), ['is_deleted' => 1], ['id' => $id, 'name' => 'M5 synthetic historical fixture'])) {
        throw new RuntimeException('Could not exclude a fixture candidate.');
    }
    return;
}
if ($action === 'revoke' || $action === 'restore') {
    $user = $rows(User::getTable(), ['name' => 'cnm3-admin'])[0];
    $DB->update(ProfileRight::getTable(), ['rights' => $action === 'revoke' ? 0 : UPDATE],
        ['profiles_id' => $user['profiles_id'], 'name' => AdminAccess::HISTORICAL]);
    return;
}

if ($action === 'batch') {
    echo HistoricalWorker::runOneBatch($DB), PHP_EOL;
    return;
}
if ($action === 'automatic_action') {
    $task = new CronTask();
    if (!$task->getFromDBbyName(HistoricalWorker::class, HistoricalWorker::ACTION)) {
        throw new RuntimeException('Missing native automatic action.');
    }
    echo CronTask::launch(-CronTask::MODE_EXTERNAL, 1, HistoricalWorker::ACTION), PHP_EOL;
    return;
}

if ($action === 'pause_insert') {
    $DB->doQuery('CREATE TRIGGER cn_m5_fixture BEFORE INSERT ON ' . S::REFERENCES
        . " FOR EACH ROW BEGIN IF NEW.reference LIKE 'M5I-%' AND IS_USED_LOCK('cn_m5_fixture_gate') IS NOT NULL"
        . " AND GET_LOCK('cn_m5_fixture_gate', 20) = 1 THEN DO RELEASE_LOCK('cn_m5_fixture_gate'); END IF; END");
    return;
}
if ($action === 'fail_candidate') {
    $DB->doQuery('CREATE TRIGGER cn_m5_fixture BEFORE UPDATE ON ' . S::CANDIDATES
        . " FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic M5 recovery check'");
    return;
}
if ($action === 'remove_trigger') {
    $DB->doQuery('DROP TRIGGER cn_m5_fixture');
    return;
}
if ($action === 'hold_gate') {
    if ((int) $DB->doQuery("SELECT GET_LOCK('cn_m5_fixture_gate', 5)")->fetch_row()[0] !== 1) {
        throw new RuntimeException('Could not lock the fixture gate.');
    }
    echo "ready\n";
    $release = trim((string) fgets(STDIN));
    $DB->doQuery("SELECT RELEASE_LOCK('cn_m5_fixture_gate')");
    if ($release !== 'release') {
        throw new RuntimeException('Invalid fixture gate signal.');
    }
    return;
}
if (in_array($action, ['batch_waiting', 'interrupt_batch', 'live_waiting'], true)) {
    $count = 0;
    foreach ($DB->doQuery('SHOW FULL PROCESSLIST') as $row) {
        $query = $row['Info'] ?? '';
        if ($row['db'] !== 'glpi_customnumbering_scratch_m4_copy') {
            continue;
        }
        if ($action === 'live_waiting' && str_contains($query, S::SEQUENCES) && str_contains($query, 'FOR UPDATE')) {
            ++$count;
        } elseif ($action !== 'live_waiting' && strcasecmp($row['State'] ?? '', 'user lock') === 0
            && (str_contains($query, 'cn_m5_fixture_gate') || str_contains($query, S::REFERENCES))) {
            if ($action === 'interrupt_batch') {
                $DB->doQuery('KILL CONNECTION ' . (int) $row['Id']);
            }
            ++$count;
        }
    }
    echo $count, PHP_EOL;
    return;
}
throw new RuntimeException('Unknown M5 fixture operation.');
