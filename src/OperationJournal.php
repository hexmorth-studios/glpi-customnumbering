<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DateTimeImmutable;
use DateTimeZone;
use DBmysql;
use Glpi\DBAL\QueryFunction;
use Glpi\DBAL\QueryIdentifier;
use Glpi\DBAL\QuerySubQuery;

final class OperationJournal
{
    public static function operation(DBmysql $db, string $id): ?array
    {
        StorageSchema::requireReady($db);
        if (!self::validId($id)) {
            return null;
        }

        $row = $db->request([
            'SELECT' => ['o.*', ...self::candidateCounts()],
            'FROM' => StorageSchema::OPERATIONS . ' AS o',
            'WHERE' => ['o.id' => $id],
        ])->current();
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

        $rows = $db->request([
            'SELECT' => ['o.*', 's.prefix', 's.digits', ...self::candidateCounts()],
            'FROM' => StorageSchema::OPERATIONS . ' AS o',
            'LEFT JOIN' => [StorageSchema::SERIES . ' AS s' => ['ON' => ['s' => 'id', 'o' => 'series_id']]],
            'WHERE' => ['o.record_type' => $type],
            'ORDER' => 'o.id DESC',
            'LIMIT' => 50,
        ]);
        return iterator_to_array($rows, false);
    }

    /**
     * Read progress in the same statement as the operation to keep a consistent snapshot.
     *
     * @return list<QuerySubQuery>
     */
    private static function candidateCounts(): array
    {
        $counts = [];
        foreach (['candidate_count' => null, 'assigned' => 'assigned', 'skipped' => 'skipped'] as $alias => $status) {
            $where = ['operation_id' => new QueryIdentifier('o.id')];
            if ($status !== null) {
                $where['status'] = $status;
            }
            $counts[] = new QuerySubQuery([
                'SELECT' => ['COUNT' => '*'],
                'FROM' => StorageSchema::CANDIDATES,
                'WHERE' => $where,
            ], $alias);
        }
        return $counts;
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
            $conditions['a.id'] = ['<', $before];
        }

        foreach ($filters as $field => $value) {
            if ($value === '') {
                continue;
            }
            if (!is_string($value)) {
                throw new \InvalidArgumentException('Invalid audit filter.');
            }
            if (in_array($field, ['actor_id', 'operation_id'], true) && self::validId($value)) {
                $conditions["a.$field"] = $value;
            } elseif ($field === 'record_type' && in_array($value, StorageSchema::TYPES, true)) {
                $conditions['a.record_type'] = $value;
            } elseif (in_array($field, ['action', 'outcome'], true) && preg_match('/\A[a-z_]{1,64}\z/', $value)) {
                $conditions["a.$field"] = ['=', $value];
            } elseif (in_array($field, ['from', 'through'], true)
                && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $date)
                && checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                if ($field === 'through') {
                    // Advance the calendar date before resolving local midnight across DST changes.
                    $value = (new DateTimeImmutable($value, new DateTimeZone('UTC')))->modify('+1 day')->format('x-m-d');
                }
                $epoch = (new DateTimeImmutable($value, $zone ?? new DateTimeZone('UTC')))->getTimestamp();
                $comparison = $field === 'from' ? '>=' : '<';
                $conditions[] = ['RAW' => ['UNIX_TIMESTAMP(a.date_creation)' => [$comparison, $epoch]]];
            } else {
                throw new \InvalidArgumentException('Enter a valid audit filter value.');
            }
        }
        if (!empty($filters['from']) && !empty($filters['through']) && $filters['from'] > $filters['through']) {
            throw new \InvalidArgumentException('The start date must be on or before the end date.');
        }
        $rows = $db->request([
            'SELECT' => ['a.*', 'u.name AS actor_name', QueryFunction::unixTimestamp('a.date_creation', 'created_epoch')],
            'FROM' => StorageSchema::AUDIT . ' AS a',
            'LEFT JOIN' => ['glpi_users AS u' => ['ON' => ['u' => 'id', 'a' => 'actor_id']]],
            'WHERE' => $conditions,
            'ORDER' => 'a.id DESC',
            'LIMIT' => max(1, min(51, $limit)),
        ]);
        $events = [];
        foreach ($rows as $row) {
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
