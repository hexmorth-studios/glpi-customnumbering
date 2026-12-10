<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use Change;
use DBmysql;
use InvalidArgumentException;
use Problem;
use RuntimeException;
use Ticket;

final class NativeNumberingRecords
{
    private const CHUNK = 500;

    public static function nativeType(string $type): array
    {
        return match ($type) {
            'incident' => [Ticket::class, Ticket::INCIDENT_TYPE],
            'request' => [Ticket::class, Ticket::DEMAND_TYPE],
            'change' => [Change::class, null],
            'problem' => [Problem::class, null],
            default => throw new InvalidArgumentException('Invalid record type.'),
        };
    }

    public static function lockRange(DBmysql $db, array $types, ?int $upper = null): void
    {
        $tables = [];
        foreach ($types as $type) {
            [$class] = self::nativeType($type);
            $tables[$class::getTable()] = true;
        }
        // A fixed order also applies when Incident and Request share the native Ticket table.
        ksort($tables);
        $limit = self::CHUNK;
        foreach (array_keys($tables) as $table) {
            $engine = $db->doQuery("SELECT ENGINE FROM information_schema.TABLES"
                . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'")->fetch_row()[0] ?? null;
            if ($engine !== 'InnoDB') {
                throw new RuntimeException('Native numbering eligibility cannot be locked on this storage engine.');
            }
            $last = 0;
            $bound = $upper === null ? "" : " AND id <= $upper";
            do {
                $rows = $db->doQuery("SELECT id FROM `$table` FORCE INDEX (PRIMARY)"
                    . " WHERE id > $last$bound ORDER BY id LIMIT $limit FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
                if ($rows !== []) {
                    $last = (int) end($rows)['id'];
                }
            } while (count($rows) === $limit);
        }
    }

    public static function scan(DBmysql $db, string $type, ?int $upper = null, bool $eligibleOnly = true): iterable
    {
        [$class, $ticketType] = self::nativeType($type);
        $table = $class::getTable();
        // GLPI stores ITIL templates separately. Honour the template flag where present.
        $template = $db->fieldExists($table, 'is_template') ? 'n.is_template' : '0';
        $where = $eligibleOnly ? " AND n.is_deleted = 0 AND $template = 0" : '';
        if ($ticketType !== null) {
            $where .= " AND n.type = $ticketType";
        }
        if ($upper !== null) {
            $where .= " AND n.id <= $upper";
        }
        $flags = $eligibleOnly ? '' : ", n.is_deleted, $template AS is_template";
        $references = StorageSchema::REFERENCES;
        $last = 0;
        $limit = self::CHUNK;
        do {
            $rows = $db->doQuery("SELECT n.id AS items_id, '$class' AS itemtype, r.id AS reference_id,"
                . ' r.record_type AS old_record_type, r.series_id AS old_series_id, r.sequence_number AS old_sequence_number,'
                . ' r.reference AS old_reference, r.date_creation AS old_date_creation, r.date_mod AS old_date_mod' . $flags
                . " FROM `$table` n LEFT JOIN `$references` r ON r.itemtype = '$class' AND r.items_id = n.id"
                . " WHERE n.id > $last$where ORDER BY n.id LIMIT $limit")->fetch_all(MYSQLI_ASSOC);
            foreach ($rows as $row) {
                $last = (int) $row['items_id'];
                yield $row;
            }
        } while (count($rows) === $limit);
    }
}
