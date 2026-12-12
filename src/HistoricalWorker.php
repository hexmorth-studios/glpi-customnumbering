<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use CronTask;
use DBmysql;
use Glpi\DBAL\QueryFunction;
use Glpi\Exception\Http\AccessDeniedHttpException;
use InvalidArgumentException;
use RuntimeException;
use Session;
use Throwable;

final class HistoricalWorker
{
    public const ACTION = 'HistoricalNumbering';
    public const BATCH = 100;
    public const MANAGED = ['pending', 'running', 'paused', 'failed'];

    public static function cronInfo(string $name): array
    {
        return $name === self::ACTION ? ['description' => 'Assign reserved Custom Numbering references to existing records'] : [];
    }

    public static function cronHistoricalNumbering(CronTask $task): int
    {
        global $DB;
        try {
            $processed = self::runOneBatch($DB);
            $task->addVolume($processed);
            return $processed > 0 ? 1 : 0;
        } catch (Throwable) {
            $task->log('Historical numbering could not finish a batch. Review the job in Operations.');
            return -1;
        }
    }

    public static function runOneBatch(DBmysql $db): int
    {
        StorageSchema::requireReady($db);
        $job = $db->request([
            'FROM' => StorageSchema::OPERATIONS,
            'WHERE' => [
                'NOT' => ['active_record_type' => null],
                'status' => ['pending', 'running'],
                'RAW' => ["JSON_UNQUOTE(JSON_EXTRACT(selection, '$.kind'))" => HistoricalNumbering::KIND],
            ],
            'ORDER' => [QueryFunction::coalesce(['date_mod', 'date_creation']), 'id'],
            'LIMIT' => 1,
        ])->current();
        if ($job === null) {
            return 0;
        }

        try {
            $candidates = self::batch($db, $job);
            return self::transaction($db, static function () use ($db, $job, $candidates): int {
                [$class, $ticketType] = NativeNumberingRecords::nativeType($job['record_type']);
                $records = self::lockNativeCandidates($db, $class, $candidates);
                self::lockNumbering($db, $job['record_type']);
                $locked = self::lockJob($db, (string) $job['id']);
                if (!self::sameBatch($locked, $job)) {
                    return 0;
                }

                $current = SeriesOperation::current($db, $job['record_type']);
                self::assertSeries($locked, $current);
                $selection = self::selection($locked);
                if (!$current['is_enabled'] || !AdminAccess::historicalGrant($db, (int) $job['actor_id'], $selection['profile'], true)) {
                    self::transition($db, $locked, 'paused', (int) $locked['actor_id'],
                        $current['is_enabled'] ? 'approval_revoked' : 'numbering_disabled');
                    return 0;
                }
                if ($candidates === []) {
                    throw new RuntimeException('The reserved candidate batch is missing.');
                }

                $reasons = [];
                $assigned = 0;
                $cursor = (int) $locked['committed_ordinal'];
                $reserved = (int) $locked['reserved_count'];
                $refs = StorageSchema::REFERENCES;
                foreach ($candidates as $candidate) {
                    $ordinal = (int) $candidate['ordinal'];
                    $id = (int) $candidate['items_id'];
                    if ($candidate['itemtype'] !== $class || $ordinal !== $cursor + 1 || $ordinal > $reserved
                        || $id < 1 || $id > (int) $locked['upper_items_id']) {
                        throw new RuntimeException('Historical candidate order does not match its reservation.');
                    }
                    $cursor = $ordinal;
                    $native = $records[$id] ?? null;
                    $reason = match (true) {
                        $native === null => 'missing_record',
                        (bool) $native['is_deleted'] => 'deleted',
                        (bool) ($native['is_template'] ?? false) => 'template',
                        $ticketType !== null && (int) $native['type'] !== $ticketType => 'reclassified',
                        $current['numbering_mode'] === StorageSchema::ADVANCED && $id < (int) $current['min_glpi_id'] => 'below_minimum',
                        $db->request(['FROM' => $refs, 'WHERE' => ['itemtype' => $class, 'items_id' => $id], 'LIMIT' => 1])
                            ->current() !== null => 'already_numbered',
                        default => null,
                    };
                    if ($reason === null) {
                        $number = (int) $locked['reserved_from'] + $ordinal - 1;
                        HistoricalNumbering::written($db->insert($refs, [
                            'itemtype' => $class, 'items_id' => $id, 'record_type' => $job['record_type'],
                            'series_id' => $locked['series_id'], 'sequence_number' => $number,
                            'reference' => HistoricalNumbering::format($current, $number),
                        ]));
                        ++$assigned;
                    } else {
                        $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                    }
                    HistoricalNumbering::written($db->update(StorageSchema::CANDIDATES,
                        ['status' => $reason === null ? 'assigned' : 'skipped', 'outcome_code' => $reason],
                        ['id' => $candidate['id'], 'status' => 'pending']));
                }
                $finished = $cursor === $reserved;
                $status = $finished ? 'completed' : 'running';
                HistoricalNumbering::written($db->update(StorageSchema::OPERATIONS, [
                    'status' => $status, 'active_record_type' => $finished ? null : $job['record_type'],
                    'committed_ordinal' => $cursor, 'date_mod' => date('Y-m-d H:i:s'), 'failure_code' => null,
                ], ['id' => $job['id']]));
                AuditLog::historical($db, 'historical_batch', $job['record_type'], (string) $job['id'], (int) $job['actor_id'],
                    count($candidates), ['status' => $locked['status'], 'processed' => (int) $locked['committed_ordinal']],
                    ['status' => $status, 'processed' => $cursor, 'assigned' => $assigned, 'skipped' => $reasons]);
                return count($candidates);
            });
        } catch (Throwable $failure) {
            self::transaction($db, static function () use ($db, $job): void {
                self::lockNumbering($db, $job['record_type']);
                $current = self::lockJob($db, (string) $job['id']);
                if (self::sameBatch($current, $job)) {
                    self::transition($db, $current, 'failed', (int) $job['actor_id'], 'batch_rolled_back');
                }
            });
            throw $failure;
        }
    }

    public static function control(DBmysql $db, string $id, string $type, string $command): void
    {
        StorageSchema::requireReady($db);
        self::transaction($db, static function () use ($db, $id, $type, $command): void {
            self::lockNumbering($db, $type);
            if (!AdminAccess::canRunHistorical($db, true)) {
                throw new AccessDeniedHttpException();
            }
            $job = self::lockJob($db, $id);
            if ($job === null || $job['record_type'] !== $type || !self::isProductJob($job)
                || !in_array($job['status'], self::MANAGED, true)) {
                throw new InvalidArgumentException('The historical operation is no longer available for this action.');
            }

            $actor = (int) Session::getLoginUserID();
            if ($command === 'pause' && in_array($job['status'], ['pending', 'running'], true)) {
                self::transition($db, $job, 'paused', $actor, 'manual_pause');
                return;
            }
            if ($command === 'resume' && in_array($job['status'], ['paused', 'failed'], true)) {
                $current = SeriesOperation::current($db, $type);
                self::assertSeries($job, $current);
                $selection = self::selection($job);
                if (!$current['is_enabled']) {
                    throw new InvalidArgumentException('Enable numbering before resuming this operation.');
                }
                if (!AdminAccess::historicalGrant($db, (int) $job['actor_id'], $selection['profile'], true)) {
                    throw new InvalidArgumentException('The approving administrator no longer has the required historical numbering grant.');
                }
                self::transition($db, $job, 'pending', $actor);
                return;
            }
            if ($command === 'cancel') {
                self::transition($db, $job, 'cancelled', $actor);
                return;
            }
            throw new InvalidArgumentException('This action is unavailable in the current operation state.');
        });
    }

    public static function pauseWhenDisabled(DBmysql $db, string $type, ?int $actor): void
    {
        // ConfigurationStore already holds the sequence row lock and transaction.
        $row = $db->request(['FROM' => StorageSchema::OPERATIONS, 'WHERE' => [
            'active_record_type' => $type, 'status' => ['pending', 'running'],
        ]])->current();
        if ($row !== null && self::isProductJob($row)) {
            self::transition($db, $row, 'paused', $actor ?? (int) $row['actor_id'], 'numbering_disabled');
        }
    }

    public static function isProductJob(array $job): bool
    {
        return (self::selection($job)['kind'] ?? null) === HistoricalNumbering::KIND;
    }

    private static function selection(array $job): array
    {
        $selection = $job['selection'] ?? [];
        return is_string($selection) ? (json_decode($selection, true, flags: JSON_THROW_ON_ERROR) ?? []) : $selection;
    }

    private static function sameBatch(?array $locked, array $job): bool
    {
        return $locked !== null && in_array($locked['status'], ['pending', 'running'], true)
            && (string) $locked['committed_ordinal'] === (string) $job['committed_ordinal'];
    }

    private static function assertSeries(array $job, array $current): void
    {
        $settings = self::selection($job)['settings'] ?? null;
        $expected = HistoricalNumbering::settings($current);
        // MySQL may reorder object keys when storing selections in a native JSON column.
        if (is_array($settings)) {
            ksort($settings);
        }
        ksort($expected);
        if ((string) $job['series_id'] !== (string) $current['active_series_id']
            || $settings !== $expected
            || (int) $job['reserved_from'] + (int) $job['reserved_count'] > (int) $current['next_number']) {
            throw new RuntimeException('Historical reservation no longer matches the active series.');
        }
    }

    private static function transition(DBmysql $db, array $job, string $status, int $actor, ?string $code = null): void
    {
        $updates = ['status' => $status, 'failure_code' => $code, 'date_mod' => date('Y-m-d H:i:s')];
        $gaps = 0;
        if ($status === 'cancelled') {
            HistoricalNumbering::written($db->update(StorageSchema::CANDIDATES, ['status' => 'skipped', 'outcome_code' => 'cancelled'],
                ['operation_id' => $job['id'], 'status' => 'pending']));
            $gaps = $db->affectedRows();
            $updates += ['active_record_type' => null];
        }
        HistoricalNumbering::written($db->update(StorageSchema::OPERATIONS, $updates, ['id' => $job['id']]));
        $event = $status === 'pending' ? 'historical_resumed' : 'historical_' . $status;
        AuditLog::historical($db, $event, $job['record_type'], (string) $job['id'], $actor, $gaps,
            ['status' => $job['status'], 'processed' => $job['committed_ordinal']],
            ['status' => $status, 'unprocessed_reservations_closed' => $gaps], code: $code);
    }

    private static function batch(DBmysql $db, array $job): array
    {
        return iterator_to_array($db->request([
            'FROM' => StorageSchema::CANDIDATES,
            'WHERE' => ['operation_id' => $job['id'], 'status' => 'pending', 'ordinal' => ['>', $job['committed_ordinal']]],
            'ORDER' => ['ordinal'], 'LIMIT' => self::BATCH,
        ]), false);
    }

    private static function lockNativeCandidates(DBmysql $db, string $class, array $candidates): array
    {
        if ($candidates === []) {
            return [];
        }
        $table = $class::getTable();
        $ids = implode(',', array_map('intval', array_column($candidates, 'items_id')));
        $columns = $class === \Ticket::class ? 'id, is_deleted, type' : 'id, is_deleted';
        if ($db->fieldExists($table, 'is_template')) {
            $columns .= ', is_template';
        }
        $rows = $db->doQuery("SELECT $columns FROM `$table` FORCE INDEX (PRIMARY) WHERE id IN ($ids) ORDER BY id FOR UPDATE")
            ->fetch_all(MYSQLI_ASSOC);
        return array_column($rows, null, 'id');
    }

    private static function lockNumbering(DBmysql $db, string $type): void
    {
        if (!in_array($type, StorageSchema::TYPES, true)
            || ConfigurationStore::lockRow($db, StorageSchema::SEQUENCES, $type) === null
            || ConfigurationStore::lockRow($db, StorageSchema::CONFIGS, $type) === null) {
            throw new RuntimeException('Could not lock the historical numbering configuration.');
        }
    }

    private static function lockJob(DBmysql $db, string $id): ?array
    {
        if (!OperationJournal::validId($id)) {
            throw new InvalidArgumentException('Invalid historical operation ID.');
        }
        $table = StorageSchema::OPERATIONS;
        return $db->doQuery("SELECT * FROM `$table` WHERE id = $id FOR UPDATE")->fetch_assoc();
    }

    private static function transaction(DBmysql $db, callable $work): mixed
    {
        $db->beginTransaction();
        try {
            $result = $work();
            $db->commit();
            return $result;
        } catch (Throwable $failure) {
            $db->rollBack();
            throw $failure;
        }
    }
}
