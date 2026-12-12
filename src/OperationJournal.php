<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DateTimeImmutable;
use DateTimeZone;
use DBmysql;

final class OperationJournal
{
    public static function operation(DBmysql $db, string $id): ?array
    {
        StorageSchema::requireReady($db);
        if (!self::validId($id)) {
            return null;
        }

        $operations = StorageSchema::OPERATIONS;
        $candidates = StorageSchema::CANDIDATES;
        $row = $db->doQuery(<<<SQL
            SELECT o.*,
                (SELECT COUNT(*) FROM `$candidates` c WHERE c.operation_id = o.id) AS candidate_count,
                (SELECT COUNT(*) FROM `$candidates` c WHERE c.operation_id = o.id AND c.status = 'assigned') AS assigned,
                (SELECT COUNT(*) FROM `$candidates` c WHERE c.operation_id = o.id AND c.status = 'skipped') AS skipped
            FROM `$operations` o WHERE o.id = $id
            SQL)->fetch_assoc();
        if ($row === null) {
            return null;
        }
        $row['selection'] = json_decode($row['selection'], true, flags: JSON_THROW_ON_ERROR);
        foreach (['id', 'series_id', 'config_revision', 'actor_id', 'upper_items_id', 'reserved_from',
            'reserved_count', 'committed_ordinal', 'candidate_count', 'assigned', 'skipped'] as $field) {
            $row[$field] = isset($row[$field]) ? (string) $row[$field] : null;
        }

        return $row;
    }

    public static function operationsFor(DBmysql $db, string $type): array
    {
        StorageSchema::requireReady($db);
        if (!in_array($type, StorageSchema::TYPES, true)) {
            return [];
        }

        $operations = StorageSchema::OPERATIONS;
        $candidates = StorageSchema::CANDIDATES;
        $series = StorageSchema::SERIES;
        return $db->doQuery(<<<SQL
            SELECT o.*, s.prefix, s.digits,
                (SELECT COUNT(*) FROM `$candidates` c WHERE c.operation_id = o.id) AS candidate_count,
                (SELECT COUNT(*) FROM `$candidates` c WHERE c.operation_id = o.id AND c.status = 'assigned') AS assigned,
                (SELECT COUNT(*) FROM `$candidates` c WHERE c.operation_id = o.id AND c.status = 'skipped') AS skipped
            FROM `$operations` o LEFT JOIN `$series` s ON s.id = o.series_id WHERE o.record_type = '$type' ORDER BY o.id DESC LIMIT 50
            SQL)->fetch_all(MYSQLI_ASSOC);
    }

    public static function auditPage(
        DBmysql $db,
        ?string $before = null,
        array $filters = [],
        int $limit = 50,
        ?DateTimeZone $zone = null
    ): array {
        StorageSchema::requireReady($db);
        $conditions = [];
        if ($before !== null) {
            if (!self::validId($before)) {
                throw new \InvalidArgumentException('Invalid audit page cursor.');
            }
            $conditions[] = "a.id < $before";
        }

        foreach ($filters as $field => $value) {
            if ($value === '') {
                continue;
            }
            if (!is_string($value)) {
                throw new \InvalidArgumentException('Invalid audit filter.');
            }
            if (in_array($field, ['actor_id', 'operation_id'], true) && self::validId($value)) {
                $conditions[] = "a.$field = $value";
            } elseif ($field === 'record_type' && in_array($value, StorageSchema::TYPES, true)) {
                $conditions[] = "a.record_type = '$value'";
            } elseif (in_array($field, ['action', 'outcome'], true) && preg_match('/\A[a-z_]{1,64}\z/', $value)) {
                $conditions[] = "a.$field = '$value'";
            } elseif (in_array($field, ['from', 'through'], true)
                && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $date)
                && checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                if ($field === 'through') {
                    // Advance the calendar date before resolving local midnight across DST changes.
                    $value = (new DateTimeImmutable($value, new DateTimeZone('UTC')))->modify('+1 day')->format('x-m-d');
                }
                $epoch = (new DateTimeImmutable($value, $zone ?? new DateTimeZone('UTC')))->getTimestamp();
                $comparison = $field === 'from' ? '>=' : '<';
                $conditions[] = "UNIX_TIMESTAMP(a.date_creation) $comparison $epoch";
            } else {
                throw new \InvalidArgumentException('Enter a valid audit filter value.');
            }
        }
        if (!empty($filters['from']) && !empty($filters['through']) && $filters['from'] > $filters['through']) {
            throw new \InvalidArgumentException('The start date must be on or before the end date.');
        }
        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $limit = max(1, min(51, $limit));
        $events = [];
        $table = StorageSchema::AUDIT;
        foreach ($db->doQuery("SELECT a.*, u.name AS actor_name, UNIX_TIMESTAMP(a.date_creation) AS created_epoch
            FROM `$table` a LEFT JOIN glpi_users u ON u.id = a.actor_id $where ORDER BY a.id DESC LIMIT $limit") as $row) {
            $row['date_creation'] = gmdate('Y-m-d\TH:i:s\Z', (int) $row['created_epoch']);
            unset($row['created_epoch']);
            foreach (['id', 'actor_id', 'affected_count', 'operation_id'] as $field) {
                $row[$field] = isset($row[$field]) ? (string) $row[$field] : null;
            }
            foreach (['value_before', 'value_after'] as $field) {
                $row[$field] = $row[$field] === null ? null : json_decode($row[$field], true, flags: JSON_THROW_ON_ERROR);
            }
            $events[] = $row;
        }

        return $events;
    }

    public static function validId(string $id): bool
    {
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $id) === 1
            && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0);
    }
}
