<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\BulkReset;
use GlpiPlugin\Customnumbering\ConfigurationStore;
use GlpiPlugin\Customnumbering\HistoricalNumbering;
use GlpiPlugin\Customnumbering\HistoricalWorker;
use GlpiPlugin\Customnumbering\NativeNumberingRecords;
use GlpiPlugin\Customnumbering\OperationJournal;
use GlpiPlugin\Customnumbering\SeriesIntent;
use GlpiPlugin\Customnumbering\StorageSchema as S;

$root = realpath(getenv('GLPI_CUSTOMNUMBERING_M6B_ROOT') ?: '') ?: '';
$fixture = dirname($root);
$socket = $fixture . '/run/db.sock';
if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M6B') !== 'ALLOW_DISPOSABLE_BENCHMARK'
    || $root === '' || !is_file("$root/vendor/autoload.php") || ini_get('mysqli.default_socket') !== $socket
    || filetype($socket) !== 'socket' || disk_free_space($fixture) < 8 * 1024 ** 3) {
    throw new RuntimeException('A dedicated GLPI root, private MariaDB socket and 8 GiB free disk are required.');
}
require "$root/vendor/autoload.php";
(new \Glpi\Kernel\Kernel())->boot();
[$database, $socketOnly, $serverSocket, $dataDirectory] = $DB->doQuery(
    'SELECT DATABASE(), @@skip_networking, @@socket, @@datadir'
)->fetch_row();
if ($database !== 'cn_m6b_perf' || (int) $socketOnly !== 1 || $serverSocket !== $socket
    || realpath($dataDirectory) !== $fixture . '/db' || $DB->dbhost !== 'localhost'
    || !defined('GLPI_VERSION') || GLPI_VERSION !== '12.0.3'
    || !Plugin::isPluginActive('customnumbering') || S::VERSION !== 2 || !S::isReady($DB)) {
    throw new RuntimeException('Unexpected performance fixture runtime.');
}
require __DIR__ . '/MeasuredDatabase.php';
$DB = new MeasuredDatabase();
$DB->resetMeasurements();
$DB->doQuery("SET SESSION max_statement_time = 120");

function report(string $event, mixed $data): void
{
    echo json_encode(['event' => $event, 'data' => $data], JSON_THROW_ON_ERROR) . "\n";
    flush();
}

function requireCheck(bool $result, string $description): void
{
    if (!$result) {
        throw new RuntimeException($description);
    }
    report('verified', $description);
}

function fixtureLogin(): void
{
    global $DB;
    $user = $DB->request(['FROM' => User::getTable(), 'WHERE' => ['name' => 'glpi']])->current();
    $assignment = $DB->request(['FROM' => Profile_User::getTable(), 'WHERE' => [
        'users_id' => $user['id'], 'entities_id' => 0, 'is_recursive' => 1,
    ]])->current();
    session_start();
    $_SESSION['glpiID'] = (int) $user['id'];
    $_SESSION['glpiauthtype'] = Auth::DB_GLPI;
    $_SESSION['glpiactiveprofile'] = [
        'id' => (int) $assignment['profiles_id'], 'interface' => 'central',
        ...ProfileRight::getProfileRights($assignment['profiles_id']),
    ];
    $_SESSION['glpi_activeentities'] = [0];
    $_SESSION['glpiactive_entity'] = 0;
    $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s');
    $_SESSION['glpilist_limit'] = 10;
}

function settings(array $types, string $label): array
{
    $input = [];
    foreach ($types as $type) {
        $input[$type] = ['prefix' => "M6B-$label-$type-", 'digits' => '7', 'start_number' => '1'];
    }
    return BulkReset::proposals($types, $input);
}

function verifiedIntent(string $action, string $type, string $digest, array $proposal): array
{
    // Exercise the production writer after native verification. Authorization, sealing and database checks still run.
    $binding = SeriesIntent::binding($action, $type, $digest);
    $intent = SeriesIntent::prepare($binding, $proposal, 'Disposable M6-B workload');
    $intent['state'] = 'verified';
    return $intent;
}

function scalar(string $sql): int
{
    global $DB;
    return (int) $DB->doQuery($sql)->fetch_row()[0];
}

function statusMetrics(): array
{
    global $DB;
    $result = $DB->doQuery("SHOW GLOBAL STATUS WHERE Variable_name IN "
        . "('Innodb_row_lock_time','Innodb_row_lock_waits','Innodb_deadlocks','Created_tmp_disk_tables','Innodb_os_log_written','Innodb_data_written')");
    return array_map('intval', array_column($result->fetch_all(MYSQLI_ASSOC), 'Value', 'Variable_name'));
}

function measured(string $label, Closure $operation, ?array $live = null, bool $fenced = false): mixed
{
    global $DB;
    $before = statusMetrics();
    $DB->resetMeasurements();
    memory_reset_peak_usage();
    $start = hrtime(true);
    if ($live !== null) {
        $kick = static function () use ($live): void {
            fwrite($live[0], "burst\n");
            fflush($live[0]);
        };
        if ($fenced) {
            $DB->afterFence = $kick;
        } else {
            $kick();
        }
    }
    $result = $operation();
    $end = hrtime(true);
    $peak = memory_get_peak_usage(true);
    $measurements = $DB->measurements();
    $liveSamples = [];
    if ($live !== null) {
        if ($DB->afterFence !== null) {
            throw new RuntimeException('The fixture did not reach the expected production lock fence.');
        }
        $line = fgets($live[1]);
        if ($line === false) {
            throw new RuntimeException('Native creation worker did not report results.');
        }
        $liveSamples = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        foreach ($liveSamples as $sample) {
            if ($sample['id'] > 0 && !$sample['numbered']) {
                throw new RuntimeException('A concurrent native record committed without a reference.');
            }
            if ($sample['id'] < 1 && !in_array($sample['error'], ['lock_wait_timeout', 'deadlock'], true)) {
                throw new RuntimeException('Concurrent native creation failed outside the measured lock limits.');
            }
        }
    }
    $failed = count(array_filter($liveSamples, static fn ($sample) => $sample['id'] < 1));
    $retries = $failed > 0 ? nativeCreate($failed) : [];
    if (count(array_filter($retries, static fn ($sample) => $sample['id'] > 0 && $sample['numbered'])) !== $failed) {
        throw new RuntimeException('A live creation blocked by the operation could not be retried after commit.');
    }
    $after = statusMetrics();
    $delta = array_map(static fn (int $v, int $a): int => $a - $v, $before, $after);
    report('measurement', [
        'label' => $label, 'ms' => ($end - $start) / 1e6, 'peak_php_bytes' => $peak,
        'started_ns' => $start, 'ended_ns' => $end, 'innodb_delta' => array_combine(array_keys($before), $delta),
        ...$measurements, 'live' => $liveSamples, 'live_retries' => $retries,
    ]);
    return $result;
}

function snapshotChecksums(array $tables): array
{
    global $DB;
    return $DB->doQuery('CHECKSUM TABLE ' . implode(', ', $tables) . ' EXTENDED')->fetch_all(MYSQLI_ASSOC);
}

function nativeCreate(int $count): array
{
    global $DB;
    $result = [];
    for ($i = 0; $i < $count; ++$i) {
        $start = hrtime(true);
        $ticket = new Ticket();
        $name = 'M6B native live creation ' . bin2hex(random_bytes(8));
        $error = null;
        try {
            $id = (int) $ticket->add(['name' => $name, 'content' => 'Synthetic benchmark',
                'entities_id' => 0, 'type' => Ticket::INCIDENT_TYPE, '_disablenotif' => true]);
        } catch (Throwable $failure) {
            $message = $failure->getMessage();
            $error = match (true) {
                str_contains($message, 'Lock wait timeout') => 'lock_wait_timeout',
                str_contains($message, 'Deadlock') => 'deadlock',
                default => 'native_error',
            };
            $id = 0;
        }
        $end = hrtime(true);
        if ($id < 1 && scalar("SELECT COUNT(*) FROM glpi_tickets WHERE name='$name'") !== 0) {
            throw new RuntimeException('GLPI reported a native write failure after the record had committed.');
        }
        $numbered = $DB->request(['FROM' => S::REFERENCES, 'WHERE' => ['itemtype' => 'Ticket', 'items_id' => $id]])
            ->current() !== null;
        $result[] = ['id' => $id, 'started_ns' => $start, 'ended_ns' => $end, 'ms' => ($end - $start) / 1e6,
            'numbered' => $numbered, 'error' => $error];
    }
    return $result;
}

function setEnabled(bool $enabled): void
{
    global $DB;
    $current = $DB->request(['FROM' => S::CONFIGS, 'WHERE' => ['record_type' => 'incident']])->current();
    ConfigurationStore::save($DB, 'incident', $current['prefix'], (string) $current['digits'],
        (string) $current['start_number'], $enabled, (string) $current['min_glpi_id'], 'include_existing',
        (int) Session::getLoginUserID());
}

function seed(int $size): array
{
    global $DB;
    if (!in_array($size, [100, 10000, 100000], true) || scalar('SELECT COUNT(*) FROM ' . S::REFERENCES) !== 0
        || scalar('SELECT COUNT(*) FROM ' . S::OPERATIONS) !== 0) {
        throw new RuntimeException('Seed requires a fresh installation and one of the approved workloads.');
    }
    $distribution = ['incident' => (int) ($size * .60), 'request' => (int) ($size * .25),
        'change' => (int) ($size * .10), 'problem' => (int) ($size * .05)];
    $refs = S::REFERENCES;
    foreach ($distribution as $type => $count) {
        $prefix = "M6B-SEED-$type-";
        ConfigurationStore::save($DB, $type, $prefix, '7', '1', true, '1', 'include_existing', (int) Session::getLoginUserID());
        [$class, $ticketType] = NativeNumberingRecords::nativeType($type);
        $table = $class::getTable();
        $offset = $type === 'request' ? $distribution['incident'] : 0;
        $column = $ticketType === null ? '' : ', type';
        $value = $ticketType === null ? '' : ", $ticketType";
        $DB->doQuery("INSERT INTO `$table` (id,name,entities_id,is_deleted,date_creation,date_mod$column)"
            . " SELECT seq+$offset,CONCAT('M6B $type ',seq),0,IF(MOD(seq,20)=0,1,0),NOW(),NOW()$value FROM seq_1_to_$count");
        $series = scalar('SELECT active_series_id FROM ' . S::CONFIGS . " WHERE record_type = '$type'");
        $part = 'FLOOR((seq-1)/5)+1';
        $DB->doQuery("INSERT INTO `$refs` (record_type,itemtype,items_id,sequence_number,reference,series_id)"
            . " SELECT '$type','$class',seq+$offset,$part,CONCAT('$prefix',LPAD($part,7,'0')),$series"
            . " FROM seq_1_to_$count WHERE MOD(seq,5)=1");
        $DB->update(S::SEQUENCES, ['next_number' => (int) ceil($count / 5) + 1], ['record_type' => $type]);
        if ($ticketType !== null) {
            $opposite = $type === 'incident' ? Ticket::DEMAND_TYPE : Ticket::INCIDENT_TYPE;
            $DB->doQuery("UPDATE `$table` SET type=$opposite"
                . " WHERE id > $offset AND id <= " . ($offset + $count) . " AND MOD(id-$offset,50)=1");
        }
    }
    foreach (['Ticket', 'Change', 'Problem'] as $class) {
        $table = $class::getTable();
        $DB->doQuery("CREATE TABLE cn_m6b_$table LIKE `$table`");
        $DB->doQuery("INSERT INTO cn_m6b_$table SELECT * FROM `$table`");
    }
    $DB->doQuery("CREATE TABLE cn_m6b_seed_refs LIKE `$refs`");
    $DB->doQuery("INSERT INTO cn_m6b_seed_refs SELECT * FROM `$refs`");
    $audit = S::AUDIT;
    $DB->doQuery("CREATE TABLE cn_m6b_seed_audit LIKE `$audit`");
    $DB->doQuery("INSERT INTO cn_m6b_seed_audit SELECT * FROM `$audit`");
    return $distribution;
}

function nativeSnapshotMatches(?int $skip): bool
{
    global $DB;
    foreach (['Ticket', 'Change', 'Problem'] as $class) {
        $table = $class::getTable();
        $columns = array_keys($DB->listFields($table));
        $compare = implode(' AND ', array_map(static fn ($name) => "n.`$name` <=> p.`$name`", $columns));
        $except = $class === 'Ticket' && $skip !== null ? "p.id <> $skip AND " : '';
        if (scalar("SELECT COUNT(*) FROM cn_m6b_$table p LEFT JOIN `$table` n ON n.id=p.id WHERE $except"
            . "(n.id IS NULL OR NOT ($compare))") !== 0) {
            return false;
        }
    }
    return true;
}

function referencesMatch(string $snapshot, string $where = '1'): bool
{
    $refs = S::REFERENCES;
    return scalar("SELECT COUNT(*) FROM `$snapshot` p LEFT JOIN `$refs` n ON n.id=p.id WHERE ($where)"
        . ' AND (n.id IS NULL OR NOT (n.itemtype=p.itemtype AND n.items_id=p.items_id AND n.record_type=p.record_type'
        . ' AND BINARY n.reference=BINARY p.reference AND n.sequence_number=p.sequence_number'
        . ' AND n.series_id <=> p.series_id AND n.date_creation <=> p.date_creation AND n.date_mod <=> p.date_mod))') === 0;
}

function verifyUniqueness(): void
{
    $refs = S::REFERENCES;
    requireCheck(scalar("SELECT COUNT(*) - COUNT(DISTINCT reference) FROM `$refs`") === 0
        && scalar("SELECT COUNT(*) - COUNT(DISTINCT itemtype, items_id) FROM `$refs`") === 0
        && scalar("SELECT COUNT(*) FROM `$refs` r LEFT JOIN glpi_tickets t ON r.itemtype='Ticket' AND t.id=r.items_id"
            . " LEFT JOIN glpi_changes c ON r.itemtype='Change' AND c.id=r.items_id"
            . " LEFT JOIN glpi_problems p ON r.itemtype='Problem' AND p.id=r.items_id"
            . ' WHERE COALESCE(t.id,c.id,p.id) IS NULL') === 0,
        'Unique formatted and native references, with no orphan assignments');
}

function storageState(): array
{
    global $DB;
    $state = [];
    foreach ([S::REFERENCES, S::OPERATIONS, S::CANDIDATES, S::AUDIT, S::RESET_MAPPINGS] as $table) {
        $state[substr($table, strlen(S::PREFIX))] = [
            'rows' => scalar("SELECT COUNT(*) FROM `$table`"),
            'allocated_bytes' => scalar('SELECT DATA_LENGTH+INDEX_LENGTH FROM information_schema.TABLES'
                . " WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table'"),
        ];
    }
    return $state;
}

function spawnLive(string $launcher): array
{
    $worker = proc_open([$launcher, __FILE__, 'live'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($worker)) {
        throw new RuntimeException('Could not start the native creation worker.');
    }
    stream_set_timeout($pipes[1], 90);
    if (trim((string) fgets($pipes[1])) !== 'ready') {
        throw new RuntimeException('Native creation worker did not boot.');
    }
    return [$pipes[0], $pipes[1], $worker];
}

function closeLive(array $live): void
{
    fclose($live[0]);
    fclose($live[1]);
    if (proc_close($live[2]) !== 0) {
        throw new RuntimeException('Native creation worker failed.');
    }
}

function countersMatch(): bool
{
    $configs = S::CONFIGS;
    $seq = S::SEQUENCES;
    $refs = S::REFERENCES;
    $ops = S::OPERATIONS;
    return scalar("SELECT COUNT(*) FROM `$configs` c JOIN `$seq` q USING (record_type) WHERE q.next_number <> GREATEST("
        . "c.start_number, COALESCE((SELECT MAX(r.sequence_number)+1 FROM `$refs` r WHERE r.series_id=c.active_series_id),0),"
        . "COALESCE((SELECT MAX(o.reserved_from+o.reserved_count) FROM `$ops` o WHERE o.series_id=c.active_series_id"
        . ' AND o.confirmed_at IS NOT NULL),0))') === 0;
}

function reserve(array $plan): string
{
    global $DB;
    $type = $plan['current']['record_type'];
    HistoricalNumbering::reserve($DB, verifiedIntent(HistoricalNumbering::KIND, $type, $plan['digest'], ['upper' => $plan['upper']]));
    $table = S::OPERATIONS;
    return (string) scalar("SELECT id FROM `$table` WHERE active_record_type='$type'");
}

function verifyHistorical(array $jobs, int $skipped): void
{
    global $DB;
    $candidates = S::CANDIDATES;
    $refs = S::REFERENCES;
    $ops = S::OPERATIONS;
    $audit = S::AUDIT;
    foreach ($jobs as $type => [$job, $expected]) {
        $pending = OperationJournal::operation($DB, $job);
        $assigned = $expected - ($type === 'incident' ? 1 : 0);
        requireCheck($pending['status'] === 'completed' && (int) $pending['candidate_count'] === $expected
            && (int) $pending['committed_ordinal'] === $expected && (int) $pending['assigned'] === $assigned
            && (int) $pending['skipped'] === ($type === 'incident' ? 1 : 0),
            "$type committed the sealed candidate set and expected gaps");
        requireCheck(scalar("SELECT COUNT(*) FROM `$candidates` c JOIN `$ops` o ON o.id=c.operation_id"
            . " LEFT JOIN `$refs` r ON r.itemtype=c.itemtype AND r.items_id=c.items_id"
            . " WHERE c.operation_id=$job AND ((c.status='assigned' AND (r.id IS NULL OR"
            . ' r.series_id <> o.series_id OR r.sequence_number <> o.reserved_from+c.ordinal-1))'
            . " OR (c.status='skipped' AND (c.items_id <> $skipped OR c.outcome_code <> 'deleted' OR r.id IS NOT NULL)))") === 0,
            "$type assignments match the reserved ordinals and skipped values stayed unused");
        requireCheck(scalar("SELECT COALESCE(SUM(affected_count),0) FROM `$audit`"
            . " WHERE action='historical_batch' AND operation_id=$job") === $expected,
            "$type progress audit covers all processed candidates");
    }
    requireCheck(countersMatch() && referencesMatch('cn_m6b_seed_refs') && nativeSnapshotMatches($skipped),
        'Historical processing preserved pre-existing references and native records, and the counters reconcile');
}

function interruption(string $launcher): void
{
    global $DB;
    $tables = [S::REFERENCES, S::OPERATIONS, S::CANDIDATES, S::SEQUENCES, S::AUDIT];
    $before = snapshotChecksums($tables);
    $process = proc_open([$launcher, __FILE__, 'interrupt-batch'],
        [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the interruption probe.');
    }
    stream_set_timeout($pipes[1], 60);
    $result = trim((string) fgets($pipes[1]));
    fclose($pipes[1]);
    requireCheck(proc_close($process) === 0 && $result === 'fixture connection terminated'
        && snapshotChecksums($tables) === $before,
        'Killing the private worker connection at the commit boundary rolled back references, candidates, counters and audit');
}

function runHistory(array $live, string $launcher): int
{
    global $DB;
    $upper = [];
    foreach (S::TYPES as $type) {
        $upper[$type] = HistoricalNumbering::upperId($DB, $type);
    }
    $initial = measured('historical-preview-concurrent', static fn () =>
        HistoricalNumbering::preview($DB, 'incident', $upper['incident']), $live);
    report('historical_preview', ['type' => 'incident', 'count' => $initial['count'], 'excluded' => $initial['excluded']]);

    $plan = HistoricalNumbering::preview($DB, 'incident', $upper['incident']);
    $cancelled = measured('historical-reserve-concurrent', static fn () => reserve($plan), $live, true);
    $operation = OperationJournal::operation($DB, $cancelled);
    requireCheck((int) $operation['candidate_count'] === $plan['count'] && countersMatch(),
        'The concurrent reservation sealed the planned cohort and live allocation continued above its range');
    measured('historical-cancel', static fn () => HistoricalWorker::control($DB, $cancelled, 'incident', 'cancel'));
    $cancel = OperationJournal::operation($DB, $cancelled);
    requireCheck($cancel['status'] === 'cancelled' && (int) $cancel['skipped'] === $plan['count']
        && (int) $cancel['reserved_from'] === (int) $operation['reserved_from'] && countersMatch(),
        'Cancellation retained the full reserved range and auditable gaps');

    $jobs = [];
    foreach (S::TYPES as $type) {
        $plan = measured("historical-preview-$type", static fn () => HistoricalNumbering::preview($DB, $type, $upper[$type]));
        if ($plan['error'] !== null) {
            throw new RuntimeException($plan['error']);
        }
        $job = measured("historical-reserve-$type", static fn () => reserve($plan));
        $jobs[$type] = [$job, $plan['count']];
        report('historical_cohort', ['type' => $type, 'upper' => $plan['upper'], 'count' => $plan['count'],
            'excluded' => $plan['excluded'], 'first' => $plan['first'], 'last' => $plan['last']]);
    }
    interruption($launcher);
    $candidates = S::CANDIDATES;
    $firstJob = $jobs['incident'][0];
    $skip = scalar("SELECT items_id FROM `$candidates` WHERE operation_id=$firstJob AND ordinal=1");
    $DB->update(Ticket::getTable(), ['is_deleted' => 1], ['id' => $skip]);

    $scheduled = schedulerSample($launcher);
    $processed = measured('historical-batch-concurrent', static fn () => HistoricalWorker::runOneBatch($DB), $live, true);
    $batches = [];
    $remaining = measured('historical-batch-drain', static function () use ($DB, &$batches): int {
        $total = 0;
        do {
            $begin = hrtime(true);
            $count = HistoricalWorker::runOneBatch($DB);
            if ($count > 0) {
                $batches[] = ['count' => $count, 'ms' => (hrtime(true) - $begin) / 1e6];
            }
            $total += $count;
        } while ($count > 0);
        return $total;
    });
    report('historical_batches', ['first' => $processed, 'remaining' => $batches,
        'scheduled_first' => $scheduled, 'processed' => $scheduled + $processed + $remaining,
        'scheduled_batches' => count($batches) + 2]);
    requireCheck($scheduled + $processed + $remaining === array_sum(array_column($jobs, 1)),
        'Completed the exact number of sealed candidates at this workload');
    $stable = snapshotChecksums([S::REFERENCES, S::CANDIDATES, S::OPERATIONS, S::AUDIT]);
    requireCheck(HistoricalWorker::runOneBatch($DB) === 0 && $stable === snapshotChecksums(
        [S::REFERENCES, S::CANDIDATES, S::OPERATIONS, S::AUDIT]), 'Repeating a completed historical run is idempotent');
    verifyHistorical($jobs, $skip);
    verifyUniqueness();
    for ($i = 0; $i < 3; ++$i) {
        measured('operations-query', static fn () => OperationJournal::operationsFor($DB, 'incident'));
        measured('audit-query-filtered', static fn () => OperationJournal::auditPage($DB, null,
            ['action' => 'historical_batch', 'from' => date('Y-m-d')]));
    }
    return $skip;
}

function verifyReset(array $plan, array $proposal, string $snapshot): void
{
    global $DB;
    $audit = S::AUDIT;
    $mapping = S::RESET_MAPPINGS;
    $refs = S::REFERENCES;
    $event = $DB->doQuery("SELECT id, affected_count, value_after FROM `$audit` WHERE action='reset_numbering'"
        . " AND outcome='success' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    $id = (int) $event['id'];
    $results = json_decode($event['value_after'], true, flags: JSON_THROW_ON_ERROR);
    requireCheck((int) $event['affected_count'] === $plan['count']
        && scalar("SELECT COUNT(*) FROM `$mapping` WHERE audit_id=$id") === $plan['count'],
        'Reset affected count equals the reviewed cohort and persisted mappings');
    foreach ($proposal as $type => $settings) {
        [$class, $nativeType] = NativeNumberingRecords::nativeType($type);
        $table = $class::getTable();
        $native = $nativeType === null ? '' : " AND n.type=$nativeType";
        $scope = count($proposal) === 1 ? " AND (p.id IS NULL OR p.record_type='$type')" : '';
        // Recompute deterministic eligibility against the pre-reset reference rows and the native fence.
        $upper = (int) $plan['native_uppers'][$type];
        $expected = "SELECT n.id, ROW_NUMBER() OVER (ORDER BY n.id) AS number FROM `$table` n"
            . " LEFT JOIN `$snapshot` p ON p.itemtype='$class' AND p.items_id=n.id"
            . " WHERE n.id <= $upper AND n.is_deleted=0$native$scope";
        $prefix = $settings['prefix'];
        $digits = $settings['digits'];
        requireCheck((int) $results[$type]['next_number'] === $plan['stats'][$type]['next']
            && $results[$type]['excluded_reclassified'] === $plan['stats'][$type]['excluded_reclassified']
            && scalar("SELECT COUNT(*) FROM ($expected) e") === $plan['stats'][$type]['count']
            && scalar("SELECT COUNT(*) FROM ($expected) e LEFT JOIN `$mapping` m ON"
                . " m.audit_id=$id AND m.itemtype='$class' AND m.items_id=e.id AND m.record_type='$type'"
                . " LEFT JOIN `$refs` r ON r.itemtype=m.itemtype AND r.items_id=m.items_id"
                . " LEFT JOIN `$snapshot` p ON p.itemtype=m.itemtype AND p.items_id=e.id"
                . " WHERE m.id IS NULL OR r.id IS NULL OR r.record_type <> '$type' OR r.sequence_number <> e.number"
                . " OR BINARY r.reference <> BINARY CONCAT('$prefix',LPAD(e.number,$digits,'0'))"
                . ' OR NOT (r.reference <=> m.new_reference AND r.series_id <=> m.new_series_id'
                . ' AND p.reference <=> m.old_reference AND p.record_type <=> m.old_record_type'
                . ' AND p.series_id <=> m.old_series_id AND p.sequence_number <=> m.old_sequence_number)'
                . ' OR (p.id IS NOT NULL AND (p.id <> r.id OR NOT (p.date_creation <=> r.date_creation)))') === 0,
            "$type mappings independently reconcile in native ID order with the previous references and next counter");
    }
    requireCheck(referencesMatch($snapshot, "NOT EXISTS (SELECT 1 FROM `$mapping` m WHERE m.audit_id=$id"
        . ' AND m.itemtype=p.itemtype AND m.items_id=p.items_id)') && countersMatch(),
        'All unmapped references stayed byte-identical and current counters reconcile after concurrent creation');
    verifyUniqueness();
}

function runReset(array $proposal, string $label, array $live, bool $abort): void
{
    global $DB;
    $type = (string) array_key_first($proposal);
    $plan = measured("$label-preview-first", static fn () => BulkReset::preview($DB, $proposal, 1));
    $lastPage = max(1, (int) ceil($plan['count'] / 100));
    $last = measured("$label-preview-last", static fn () => BulkReset::preview($DB, $proposal, $lastPage));
    for ($sample = 0; $sample < 2; ++$sample) {
        measured("$label-preview-warm", static fn () => BulkReset::preview($DB, $proposal, 1));
    }
    requireCheck($last['digest'] === $plan['digest'] && count($last['mappings']) === $plan['count'] - ($lastPage - 1) * 100,
        "$label pagination keeps the same sealed plan and returns the expected last page");
    report('reset_cohort', ['label' => $label, 'count' => $plan['count'], 'pages' => $lastPage, 'types' => $plan['stats']]);
    $refs = S::REFERENCES;
    $maps = S::RESET_MAPPINGS;
    $snapshot = 'cn_m6b_pre_' . ($label === 'reset-selected' ? 'selected' : 'all');
    $DB->doQuery("CREATE TABLE `$snapshot` LIKE `$refs`");
    $DB->doQuery("INSERT INTO `$snapshot` SELECT * FROM `$refs`");
    $reserved = snapshotChecksums([S::OPERATIONS, S::CANDIDATES]);
    foreach (array_keys($proposal) as $affected) {
        $plan['native_uppers'][$affected] = HistoricalNumbering::upperId($DB, $affected);
    }
    if ($abort) {
        $tables = [S::REFERENCES, S::RESET_MAPPINGS, S::SERIES, S::SEQUENCES, S::CONFIGS, S::AUDIT, S::OPERATIONS, S::CANDIDATES];
        $before = snapshotChecksums($tables);
        $mapping = end($plan['mappings']);
        $victim = (int) $mapping['items_id'];
        $native = $mapping['itemtype'];
        $DB->doQuery("CREATE TRIGGER cn_m6b_reset_failure BEFORE INSERT ON `$maps` FOR EACH ROW BEGIN"
            . " IF NEW.items_id=$victim AND NEW.itemtype='$native' THEN SIGNAL SQLSTATE '45000'"
            . " SET MESSAGE_TEXT='Synthetic M6-B mapping failure'; END IF; END");
        try {
            $rejected = measured("$label-rollback", static function () use ($DB, $type, $plan, $proposal): bool {
                try {
                    BulkReset::execute($DB, verifiedIntent('reset_numbering', $type, $plan['digest'], $proposal));
                } catch (Throwable $error) {
                    return str_contains($error->getMessage(), 'Synthetic M6-B mapping failure');
                }
                return false;
            });
        } finally {
            $DB->doQuery('DROP TRIGGER cn_m6b_reset_failure');
        }
        requireCheck($rejected && $before === snapshotChecksums($tables),
            'A mapping write failure rolls back the complete atomic reset and its success audit');
        $retry = BulkReset::preview($DB, $proposal, 1);
        requireCheck($retry['digest'] === $plan['digest'], 'A fresh reset preview after rollback seals the same cohort');
    }
    measured("$label-execute", static fn () =>
        BulkReset::execute($DB, verifiedIntent('reset_numbering', $type, $plan['digest'], $proposal)), $live, true);
    verifyReset($plan, $proposal, $snapshot);
    requireCheck($reserved === snapshotChecksums([S::OPERATIONS, S::CANDIDATES]),
        "$label reset preserves all confirmed reservations and candidate outcomes");
    report('storage', ['label' => $label, 'tables' => storageState()]);
}

function schedulerSample(string $launcher): int
{
    global $DB, $root;
    $operations = S::OPERATIONS;
    $readCursor = static fn (): int => scalar("SELECT COALESCE(SUM(committed_ordinal),0) FROM `$operations`");
    $before = $readCursor();
    foreach (['scheduler-unforced', 'scheduler-interval-noop'] as $label) {
        measured($label, static function () use ($root, $launcher): void {
            $process = proc_open([$launcher, "$root/front/cron.php", HistoricalWorker::ACTION],
                [0 => STDIN, 1 => ['file', '/dev/null', 'w'], 2 => STDERR], $pipes, $root);
            if (!is_resource($process) || proc_close($process) !== 0) {
                throw new RuntimeException('Native scheduler probe failed.');
            }
        });
        $after = $readCursor();
        if ($label === 'scheduler-unforced') {
            $processed = $after - $before;
            requireCheck($processed > 0 && $processed <= HistoricalWorker::BATCH, 'Native automatic action processed one bounded batch');
        } else {
            requireCheck($after === $before + $processed, 'Native scheduler honored its 60-second interval on immediate retry');
        }
    }
    return $processed;
}

function createHttpUser(): void
{
    global $DB, $fixture;
    $password = 'M6B!' . bin2hex(random_bytes(20));
    $admin = $DB->request(['FROM' => Profile::getTable(), 'WHERE' => ['name' => 'Super-Admin']])->current();
    $record = new User();
    $id = $record->add(['name' => 'cnm3-admin', 'password' => $password, 'password2' => $password,
        'is_active' => 1, 'profiles_id' => $admin['id'], 'entities_id' => 0, 'is_recursive' => 1, 'authtype' => Auth::DB_GLPI]);
    if (!$id) {
        throw new RuntimeException('Could not create the private HTTP fixture login.');
    }
    $assignment = new Profile_User();
    $criteria = ['users_id' => $id, 'profiles_id' => $admin['id'], 'entities_id' => 0, 'is_recursive' => 1];
    if (!$assignment->getFromDBByCrit($criteria) && !$assignment->add($criteria)) {
        throw new RuntimeException('Could not assign the private fixture profile.');
    }
    $passwordFile = "$fixture/run/http-password";
    file_put_contents($passwordFile, $password, LOCK_EX);
    chmod($passwordFile, 0600);
}

function setColumns(bool $reference): void
{
    global $DB;
    $actor = scalar("SELECT id FROM glpi_users WHERE name='cnm3-admin'");
    if ($actor < 1) {
        throw new RuntimeException('Missing performance fixture user.');
    }
    foreach (['Ticket', 'Change', 'Problem'] as $class) {
        $criteria = ['itemtype' => $class, 'users_id' => $actor, 'interface' => 'central'];
        $DB->delete(DisplayPreference::getTable(), $criteria);
        $columns = $reference ? [2, 1, 950001] : [2, 1];
        foreach ($columns as $rank => $option) {
            $DB->insert(DisplayPreference::getTable(), $criteria + ['num' => $option, 'rank' => $rank + 1]);
        }
    }
}

function explainQuery(string $label, string $sql, array $parameters = []): void
{
    global $DB;
    $statement = $DB->prepare('EXPLAIN ' . $sql);
    $DB->executeStatement($statement, $parameters);
    $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    report('query_plan', ['label' => $label, 'rows' => $rows]);
}

function queryPlans(): void
{
    global $DB;
    $variants = [
        'native' => [2, [2, 1]],
        'native-with-reference' => [2, [2, 1, 950001]],
        'reference' => [950001, [2, 1, 950001]],
    ];
    foreach ($variants as $label => [$column, $display]) {
        $params = Search::manageParams('Ticket', [
            'criteria' => [['field' => 1, 'searchtype' => 'contains', 'value' => 'M6B']],
            'sort' => [$column], 'order' => ['ASC'], 'start' => 0, 'list_limit' => 10, 'is_deleted' => 0,
        ], false);
        $data = Search::prepareDatasForSearch('Ticket', $params, $display);
        Search::constructSQL($data);
        $query = $data['sql']['search'];
        report('search_plan_inputs', ['label' => $label, 'sql_limit' => $data['sql']['has_sql_limit'],
            'count_queries' => count($data['sql']['count'])]);
        explainQuery("ticket-$label", $query->getQuery(), $query->getParams());
    }
    $candidates = S::CANDIDATES;
    $operations = S::OPERATIONS;
    $audit = S::AUDIT;
    $job = scalar("SELECT MAX(id) FROM `$operations` WHERE record_type='incident'");
    explainQuery('historical-candidate-batch', "SELECT * FROM `$candidates` WHERE operation_id=$job"
        . " AND status='pending' AND ordinal>0 ORDER BY ordinal LIMIT 100");
    explainQuery('historical-progress', "SELECT COUNT(*) FROM `$candidates` WHERE operation_id=$job AND status='assigned'");
    explainQuery('audit-action-date-page', "SELECT * FROM `$audit` WHERE action='historical_batch'"
        . " AND UNIX_TIMESTAMP(date_creation)>=UNIX_TIMESTAMP(CURRENT_DATE) ORDER BY id DESC LIMIT 50");
}

function lastChecks(int $skip): void
{
    $audit = S::AUDIT;
    requireCheck(nativeSnapshotMatches($skip) && scalar('SELECT COUNT(*) FROM cn_m6b_seed_audit p'
        . " LEFT JOIN `$audit` n ON n.id=p.id WHERE n.id IS NULL OR n.action<>p.action"
        . ' OR NOT (BINARY n.value_before <=> BINARY p.value_before AND BINARY n.value_after <=> BINARY p.value_after'
        . ' AND n.actor_id <=> p.actor_id AND n.date_creation <=> p.date_creation)') === 0,
        'Native seed records and original audit history are preserved through both reset scopes');
}

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) {
    return;
}

$mode = $argv[1] ?? '';
if ($mode === 'info') {
    report('environment', $DB->doQuery("SELECT VERSION() AS db, @@innodb_buffer_pool_size AS buffer_pool,"
        . " @@innodb_log_file_size AS redo_log, @@innodb_flush_log_at_trx_commit AS flush_log, @@innodb_lock_wait_timeout AS wait_timeout,"
        . " @@max_connections AS max_connections, @@tmp_table_size AS tmp_table_size")->fetch_assoc()
        + ['glpi' => GLPI_VERSION, 'php' => PHP_VERSION, 'php_memory_limit' => ini_get('memory_limit'), 'schema' => S::VERSION]);
    exit;
}

fixtureLogin();
if ($mode === 'live') {
    echo "ready\n";
    flush();
    while (fgets(STDIN) === "burst\n") {
        echo json_encode(nativeCreate(8), JSON_THROW_ON_ERROR) . "\n";
        flush();
    }
    exit;
}

if ($mode === 'interrupt-batch') {
    $thread = scalar('SELECT CONNECTION_ID()');
    $interrupted = false;
    $DB->beforeCommit = static function () use ($thread, &$interrupted): void {
        $monitor = new DB();
        $monitor->doQuery("KILL CONNECTION $thread");
        $interrupted = true;
    };
    try {
        HistoricalWorker::runOneBatch($DB);
    } catch (Throwable $error) {
        if (!$interrupted) {
            throw $error;
        }
        echo "fixture connection terminated\n";
        exit;
    }
    throw new RuntimeException('Expected fixture worker interruption.');
}

if ($mode === 'plans') {
    queryPlans();
    exit;
}

if ($mode === 'seed') {
    $size = (int) ($argv[2] ?? 0);
    report('seed', seed($size));
    createHttpUser();
    report('storage', ['label' => 'seed', 'tables' => storageState()]);
    exit;
}

if (in_array($mode, ['columns-native', 'columns-reference'], true)) {
    setColumns($mode === 'columns-reference');
    exit;
}

$launcher = getenv('GLPI_CUSTOMNUMBERING_M6B_PHP');
$size = (int) ($argv[2] ?? 0);
if ($mode !== 'benchmark' || realpath($launcher ?: '') !== $fixture . '/php'
    || !in_array($size, [100, 10000, 100000], true)
    || scalar('SELECT (SELECT COUNT(*) FROM cn_m6b_glpi_tickets) + (SELECT COUNT(*) FROM cn_m6b_glpi_changes)'
        . ' + (SELECT COUNT(*) FROM cn_m6b_glpi_problems)') !== $size
    || scalar('SELECT COUNT(*) FROM ' . S::OPERATIONS) !== 0) {
    throw new RuntimeException('Benchmark requires the matching fresh seeded cohort and private PHP launcher.');
}

setEnabled(false);
$baseline = measured('live-disabled', static fn () => nativeCreate(16));
requireCheck(count(array_filter($baseline, static fn ($row) => $row['id'] > 0 && !$row['numbered'])) === 16,
    'All native control records were created while numbering was disabled');
report('native_samples', ['label' => 'disabled', 'samples' => $baseline]);
setEnabled(true);
$baseline = measured('live-enabled', static fn () => nativeCreate(16));
requireCheck(count(array_filter($baseline, static fn ($row) => $row['id'] > 0 && $row['numbered'])) === 16,
    'Each native creation in the enabled baseline received a unique reference');
report('native_samples', ['label' => 'enabled', 'samples' => $baseline]);

$live = spawnLive($launcher);
try {
    $skip = runHistory($live, $launcher);
    report('storage', ['label' => 'historical', 'tables' => storageState()]);
    $collision = BulkReset::proposals(['incident'], [
        'incident' => ['prefix' => 'M6B-SEED-request-', 'digits' => '7', 'start_number' => '1'],
    ]);
    $message = '';
    try {
        BulkReset::preview($DB, $collision, 1);
    } catch (InvalidArgumentException $error) {
        $message = $error->getMessage();
    }
    requireCheck(str_contains($message, 'outside the reset scope'), 'A reclassified Request reference remains protected during an Incident reset');
    runReset(settings(['incident'], 'SELECTED'), 'reset-selected', $live, false);
    runReset(settings(S::TYPES, 'ALL'), 'reset-all', $live, true);
    lastChecks($skip);
} finally {
    closeLive($live);
}
report('completed', $size);
