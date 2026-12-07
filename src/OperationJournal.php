<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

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

    public static function auditPage(DBmysql $db, ?string $before = null): array
    {
        StorageSchema::requireReady($db);
        $where = '';
        if ($before !== null) {
            if (!self::validId($before)) {
                throw new \InvalidArgumentException('Invalid audit cursor.');
            }
            $where = "WHERE id < $before";
        }
        $events = [];
        $table = StorageSchema::AUDIT;
        foreach ($db->doQuery("SELECT a.*, UNIX_TIMESTAMP(date_creation) AS created_epoch
            FROM `$table` a $where ORDER BY id DESC LIMIT 50") as $row) {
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

    private static function validId(string $id): bool
    {
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $id) === 1
            && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0);
    }
}
