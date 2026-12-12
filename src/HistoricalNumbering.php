<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use Glpi\Exception\Http\AccessDeniedHttpException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class HistoricalNumbering
{
    public const KIND = 'historical_numbering';

    public static function upperId(DBmysql $db, string $type): int
    {
        [$class] = NativeNumberingRecords::nativeType($type);
        $row = $db->request([
            'SELECT' => ['MAX' => 'id AS upper_id'],
            'FROM' => $class::getTable(),
        ])->current();
        return (int) $row['upper_id'];
    }

    public static function preview(DBmysql $db, string $type, ?int $upper): array
    {
        $db->doQuery('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->beginTransaction();
        try {
            $plan = self::plan($db, $type, $upper ?? self::upperId($db, $type));
            $db->commit();
            return $plan;
        } catch (Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }
    }

    public static function reserve(DBmysql $db, array $intent): void
    {
        $binding = $intent['binding'];
        $type = $binding['type'];
        $upper = $intent['proposal']['upper'];
        $spool = tmpfile();
        if ($spool === false) {
            throw new RuntimeException('Could not stage the historical candidate selection.');
        }
        try {
            ConfigurationStore::withNamespaceTransaction($db, static function () use ($db, $intent, $binding, $type, $upper, $spool): void {
                // Native creation can take its row lock before calling the allocation hook.
                NativeNumberingRecords::lockRange($db, [$type], $upper);
                foreach (StorageSchema::TYPES as $lockedType) {
                    if (ConfigurationStore::lockRow($db, StorageSchema::SEQUENCES, $lockedType) === null) {
                        throw new RuntimeException('A numbering sequence is unavailable.');
                    }
                }
                ConfigurationStore::lockRow($db, StorageSchema::CONFIGS, $type);
                if (!AdminAccess::canRunHistorical($db, true) || !SeriesIntent::matches($intent, $intent['id'], 'verified')) {
                    throw new AccessDeniedHttpException();
                }
                $plan = self::plan($db, $type, $upper, $spool);
                if (!hash_equals($binding['revision'], $plan['digest'])) {
                    throw new InvalidArgumentException('The candidate selection or numbering changed. Prepare a fresh preview.');
                }
                if (!SeriesIntent::matches($intent, $intent['id'], 'verified')) {
                    throw new AccessDeniedHttpException();
                }
                if ($plan['error'] !== null) {
                    throw new InvalidArgumentException($plan['error']);
                }

                $current = $plan['current'];
                $now = date('Y-m-d H:i:s');
                self::written($db->insert(StorageSchema::OPERATIONS, [
                    'record_type' => $type, 'active_record_type' => $type,
                    'series_id' => $current['active_series_id'], 'config_revision' => $current['config_revision'],
                    'actor_id' => $binding['actor'], 'status' => 'pending', 'upper_items_id' => $upper,
                    'selection' => json_encode(['kind' => self::KIND, 'profile' => $binding['profile'],
                        'settings' => self::settings($current), 'digest' => $plan['digest'],
                        'excluded' => $plan['excluded']], JSON_THROW_ON_ERROR),
                    'sealed_at' => $now, 'confirmed_at' => $now, 'reason' => $intent['reason'],
                    'reserved_from' => $current['next_number'], 'reserved_count' => $plan['count'],
                ]));
                $job = (string) $db->insertId();
                [$itemtype] = NativeNumberingRecords::nativeType($type);
                if (!rewind($spool)) {
                    throw new RuntimeException('Could not read the staged candidate selection.');
                }
                $ordinal = 0;
                while (($row = fgets($spool)) !== false) {
                    self::written($db->insert(StorageSchema::CANDIDATES, [
                        'operation_id' => $job, 'ordinal' => ++$ordinal, 'itemtype' => $itemtype, 'items_id' => (int) $row,
                    ]));
                }
                if ($ordinal !== $plan['count']) {
                    throw new RuntimeException('Incomplete historical candidate selection.');
                }
                self::written($db->update(StorageSchema::SEQUENCES, ['next_number' => $plan['next']],
                    ['id' => $current['sequence_id']]));
                if ($current['legacy_backfill_available']) {
                    self::written($db->update(StorageSchema::SERIES, ['legacy_backfill_available' => 0],
                        ['id' => $current['active_series_id']]));
                }
                AuditLog::historical($db, 'historical_reserved', $type, $job, $binding['actor'], $ordinal,
                    ['next_number' => $current['next_number']], ['first' => $plan['first'], 'last' => $plan['last'],
                        'next_live' => $plan['next_reference'], 'upper_items_id' => $upper], $intent['reason']);
            }, repeatableRead: true);
        } finally {
            fclose($spool);
        }
    }

    /** @param resource|null $spool */
    private static function plan(DBmysql $db, string $type, int $upper, $spool = null): array
    {
        $current = SeriesOperation::current($db, $type);
        $capacity = SeriesStatistics::capacity($current, $current);
        $legacy = (bool) $current['legacy_backfill_available'] && $current['numbering_mode'] === StorageSchema::ADVANCED;
        $minimum = $legacy ? (int) $current['min_glpi_id'] : 1;
        $error = match (true) {
            (bool) $current['historical_outstanding'] => 'A confirmed historical operation is still outstanding for this record type.',
            !(bool) $current['is_enabled'] => 'Enable numbering before starting a historical operation.',
            !$legacy && $current['numbering_mode'] !== 'include_existing' => 'Historical Numbering requires Include existing mode or an unused migrated beta allowance.',
            default => null,
        };

        $count = 0;
        $excluded = ['already_numbered' => 0, 'deleted' => 0, 'template' => 0, 'below_minimum' => 0];
        $digest = hash_init('sha256');
        hash_update($digest, serialize([$current, $upper]));
        foreach (NativeNumberingRecords::scan($db, $type, $upper, eligibleOnly: false) as $row) {
            $id = (int) $row['items_id'];
            $reason = match (true) {
                (bool) $row['is_deleted'] => 'deleted',
                (bool) $row['is_template'] => 'template',
                $id < $minimum => 'below_minimum',
                $row['reference_id'] !== null => 'already_numbered',
                default => null,
            };
            if ($reason !== null) {
                ++$excluded[$reason];
                continue;
            }
            ++$count;
            $line = "$id\n";
            hash_update($digest, $line);
            if ($spool !== null && fwrite($spool, $line) !== strlen($line)) {
                throw new RuntimeException('Could not stage the complete historical selection.');
            }
        }
        hash_update($digest, serialize($excluded));
        $start = (int) $current['next_number'];
        $next = $start + $count;
        $remaining = (int) $capacity['remaining'] - $count;
        $first = $last = $nextReference = null;
        if ($count === 0) {
            $error ??= 'No eligible unnumbered records were found within this cutoff.';
        } elseif ($remaining < 1) {
            $error ??= 'This reservation would leave no capacity for the next live reference. Review a smaller cutoff.';
        } else {
            $first = self::format($current, $start);
            $last = self::format($current, $next - 1);
            $nextReference = self::format($current, $next);
            if ($error === null) {
                try {
                    $range = array_replace($current, ['start_number' => $start]);
                    // The first live value must also be usable after the reservation commits.
                    SeriesNamespace::assertAvailable($db, $range, $current, self::KIND, false, through: $next);
                } catch (InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                }
            }
        }
        return [
            'current' => $current, 'upper' => $upper, 'minimum' => $minimum, 'legacy' => $legacy, 'count' => $count,
            'excluded' => $excluded, 'remaining' => max(0, $remaining), 'first' => $first, 'last' => $last,
            'next' => $next, 'next_reference' => $nextReference, 'error' => $error, 'digest' => hash_final($digest),
        ];
    }

    public static function settings(array $current): array
    {
        // Toggling enablement advances the configuration revision but leaves the reservation's settings intact.
        $settings = [];
        foreach (['record_type', 'prefix', 'digits', 'start_number', 'min_glpi_id', 'numbering_mode'] as $field) {
            $settings[$field] = (string) $current[$field];
        }
        return $settings;
    }

    public static function format(array $config, int $number): string
    {
        return ReferenceFormatter::format($config['prefix'], $number, (int) $config['digits']);
    }

    public static function written(bool $ok): void
    {
        if (!$ok) {
            throw new RuntimeException('Historical numbering storage write failed.');
        }
    }
}
