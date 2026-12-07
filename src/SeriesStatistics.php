<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;

final class SeriesStatistics
{
    /**
     * All accepted counters and the exhaustion sentinel fit in a signed 64-bit integer.
     * Return decimal strings to preserve precision in JSON consumers.
     */
    public static function capacity(array $config, array $sequence): ?array
    {
        $digits = (string) ($config['digits'] ?? '');
        $start = (string) ($config['start_number'] ?? '');
        $next = (string) ($sequence['next_number'] ?? '');
        if (PHP_INT_SIZE !== 8 || !preg_match('/\A(?:[1-9]|1[0-8])\z/', $digits)
            || !preg_match('/\A[1-9][0-9]{0,17}\z/', $start)
            || !preg_match('/\A[1-9][0-9]{0,18}\z/', $next)
            || strlen($start) > (int) $digits) {
            return null;
        }

        $sentinel = 10 ** (int) $digits;
        if (strlen($next) > strlen((string) $sentinel) || strcmp(
            str_pad($next, strlen((string) $sentinel), '0', STR_PAD_LEFT),
            (string) $sentinel
        ) > 0 || (int) $next < (int) $start) {
            return null;
        }

        $exhausted = (int) $next === $sentinel;
        return [
            'total' => (string) ($sentinel - (int) $start),
            'remaining' => (string) ($sentinel - (int) $next),
            'next_number' => $exhausted ? null : $next,
            'exhausted' => $exhausted,
        ];
    }

    public static function current(DBmysql $db, string $type): array
    {
        $unavailable = ['status' => 'unavailable'];
        if (!in_array($type, StorageSchema::TYPES, true) || !StorageSchema::isReady($db)) {
            return $unavailable;
        }

        // One statement gives a consistent snapshot while live allocation continues.
        $configs = StorageSchema::CONFIGS;
        $sequences = StorageSchema::SEQUENCES;
        $series = StorageSchema::SERIES;
        $references = StorageSchema::REFERENCES;
        $operations = StorageSchema::OPERATIONS;
        $candidates = StorageSchema::CANDIDATES;
        $row = $db->doQuery(<<<SQL
            SELECT c.*, q.next_number, s.date_creation, s.inaugural_type, s.legacy_backfill_available,
                (SELECT COUNT(*) FROM `$references` r WHERE r.series_id = s.id)
                    + (SELECT COUNT(*) FROM `$references` r
                        WHERE r.series_id IS NULL AND r.record_type = s.inaugural_type) AS issued,
                (SELECT COALESCE(SUM(reserved_count), 0) FROM `$operations` o
                    WHERE o.series_id = s.id AND o.confirmed_at IS NOT NULL) AS reservation_size,
                (SELECT COUNT(*) FROM `$candidates` n JOIN `$operations` o ON o.id = n.operation_id
                    WHERE o.series_id = s.id AND o.confirmed_at IS NOT NULL AND n.status = 'pending') AS reserved,
                (SELECT COUNT(*) FROM `$candidates` n JOIN `$operations` o ON o.id = n.operation_id
                    WHERE o.series_id = s.id AND o.confirmed_at IS NOT NULL AND n.status = 'skipped') AS skipped,
                (SELECT COUNT(*) FROM `$candidates` n JOIN `$operations` o ON o.id = n.operation_id
                    WHERE o.series_id = s.id AND o.confirmed_at IS NOT NULL AND n.status = 'assigned') AS assigned
            FROM `$configs` c
            JOIN `$sequences` q ON q.record_type = c.record_type
            JOIN `$series` s ON s.id = c.active_series_id AND s.record_type = c.record_type
            WHERE c.record_type = '$type' AND s.retired_at IS NULL AND s.mode = c.numbering_mode
                AND s.prefix = c.prefix AND s.digits = c.digits AND s.start_number = c.start_number
                AND s.min_glpi_id = c.min_glpi_id
            SQL)->fetch_assoc();
        $capacity = $row === null ? null : self::capacity($row, $row);
        if ($capacity === null) {
            return $unavailable;
        }

        $used = (int) $row['next_number'] - (int) $row['start_number'];
        $known = (int) $row['issued'] + (int) $row['reserved'] + (int) $row['skipped'];
        if ($known > $used || (int) $row['assigned'] > (int) $row['issued']
            || (string) ((int) $row['reserved'] + (int) $row['skipped'] + (int) $row['assigned'])
                !== (string) $row['reservation_size']) {
            return $unavailable;
        }

        return $capacity + [
            'status' => 'available',
            'series_id' => (string) $row['active_series_id'],
            'revision' => (string) $row['config_revision'],
            'created_at' => $row['date_creation'],
            'prefix' => $row['prefix'],
            'mode' => $row['numbering_mode'],
            'enabled' => (bool) $row['is_enabled'],
            'locked' => (int) $row['issued'] > 0 || (int) $row['reservation_size'] > 0,
            'legacy_backfill_available' => (bool) $row['legacy_backfill_available'],
            'issued' => (string) $row['issued'],
            'reserved' => (string) $row['reserved'],
            'skipped' => (string) $row['skipped'],
            'unclassified_consumed' => (string) ($used - $known),
            'next_reference' => $capacity['exhausted'] ? null : ReferenceFormatter::format(
                $row['prefix'],
                (int) $capacity['next_number'],
                (int) $row['digits']
            ),
        ];
    }
}
