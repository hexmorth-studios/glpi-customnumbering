<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use Change;
use DBmysql;
use Glpi\Exception\Http\AccessDeniedHttpException;
use InvalidArgumentException;
use Problem;
use RuntimeException;
use Throwable;
use Ticket;

final class BulkReset
{
    private const CHUNK = 500;

    public static function types(string $selected, string $scope): array
    {
        if (!in_array($selected, StorageSchema::TYPES, true) || !in_array($scope, ['selected', 'all'], true)) {
            throw new InvalidArgumentException('Choose a reset scope.');
        }
        return $scope === 'all' ? StorageSchema::TYPES : [$selected];
    }

    public static function proposals(array $types, array $input): array
    {
        $proposals = [];
        foreach ($types as $type) {
            $values = $input[$type] ?? null;
            if (!is_array($values) || !is_string($values['prefix'] ?? null)
                || !is_string($values['digits'] ?? null) || !is_string($values['start_number'] ?? null)) {
                throw new InvalidArgumentException('Enter numbering settings for every affected record type.');
            }
            $proposals[$type] = ConfigurationValidator::validate(
                $type, $values['prefix'], $values['digits'], $values['start_number'], true, '1'
            ) + ['numbering_mode' => 'include_existing'];
        }
        return $proposals;
    }

    public static function preview(DBmysql $db, array $proposals, int $page): array
    {
        $db->doQuery('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->beginTransaction();
        try {
            $plan = self::plan($db, $proposals, $page);
            $db->commit();
            return $plan;
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    public static function execute(DBmysql $db, array $intent): void
    {
        $spool = tmpfile();
        if ($spool === false) {
            throw new RuntimeException('Unable to stage the reviewed reference mappings.');
        }
        try {
            ConfigurationStore::withNamespaceTransaction($db, static function () use ($db, $intent, $spool): void {
                $proposals = $intent['proposal'];

                // GLPI can hold a native row while invoking the creation hook. Take native locks
                // first. Next-key locks on the primary index prevent insert and eligibility phantoms.
                self::lockNativeRecords($db, array_keys($proposals));
                foreach (StorageSchema::TYPES as $type) {
                    if (ConfigurationStore::lockRow($db, StorageSchema::SEQUENCES, $type) === null) {
                        throw new RuntimeException('A numbering sequence is unavailable.');
                    }
                }
                foreach (array_keys($proposals) as $type) {
                    ConfigurationStore::lockRow($db, StorageSchema::CONFIGS, $type);
                }
                if (!AdminAccess::canManageSeries($db, true) || !SeriesIntent::matches($intent, $intent['id'], 'verified')) {
                    throw new AccessDeniedHttpException();
                }

                $plan = self::plan($db, $proposals, spool: $spool);
                if (!hash_equals($intent['binding']['revision'], $plan['digest'])) {
                    throw new InvalidArgumentException('Records or numbering changed after review. Prepare a fresh reset preview.');
                }
                if (!SeriesIntent::matches($intent, $intent['id'], 'verified')) {
                    throw new AccessDeniedHttpException();
                }

                $updated = [];
                foreach ($proposals as $type => $proposal) {
                    $updated[$type] = SeriesOperation::replace($db, $plan['current'][$type], $proposal, $plan['stats'][$type]['next']);
                }
                $auditId = AuditLog::reset($db, $intent, $plan['current'], $updated, $plan['count']);
                // Vacate all reviewed old values before writing any replacements. This allows
                // swaps and shifts under the original unique indexes in one transaction.
                foreach (array_chunk(array_keys($plan['old_ids']), self::CHUNK) as $ids) {
                    if (!$db->delete(StorageSchema::REFERENCES, ['id' => $ids])) {
                        throw new RuntimeException('Unable to clear reviewed references for replacement.');
                    }
                }
                if (!rewind($spool)) {
                    throw new RuntimeException('Unable to read the reviewed reference mappings.');
                }
                $written = 0;
                while (($line = fgets($spool)) !== false) {
                    $mapping = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                    self::writeMapping($db, $auditId, $mapping, $updated[$mapping['record_type']]['active_series_id']);
                    ++$written;
                }
                if ($written !== $plan['count']) {
                    throw new RuntimeException('The reviewed reference mappings were incomplete.');
                }
            }, repeatableRead: true);
        } finally {
            fclose($spool);
        }
    }

    /** @param resource|null $spool */
    private static function plan(DBmysql $db, array $proposals, int $page = 1, $spool = null): array
    {
        StorageSchema::requireReady($db);
        $current = [];
        $mappings = [];
        $count = 0;
        $offset = ($page - 1) * 100;
        $hash = hash_init('sha256');
        hash_update($hash, serialize($proposals));
        $oldIds = [];
        $reusableIds = [];
        $stats = [];
        $inaugural = [];
        foreach ($db->request(['FROM' => StorageSchema::SERIES, 'WHERE' => ['NOT' => ['inaugural_type' => null]]]) as $row) {
            $inaugural[$row['inaugural_type']] = $row['id'];
        }
        foreach ($proposals as $type => $proposal) {
            $current[$type] = SeriesOperation::current($db, $type);
            if ($current[$type]['historical_outstanding']) {
                throw new InvalidArgumentException(ucfirst($type) . ' has an outstanding confirmed historical operation.');
            }
            $number = $proposal['start_number'];
            $lastNumber = 10 ** $proposal['digits'] - 1;
            $capacity = $lastNumber - $number + 1;
            foreach (self::eligibleRecords($db, $type) as $row) {
                if ($number >= $lastNumber) {
                    throw new InvalidArgumentException(ucfirst($type)
                        . ' has insufficient capacity for existing records and the next new record.');
                }
                if ($row['reference_id'] !== null) {
                    $oldIds[$row['reference_id']] = true;
                    if (isset($proposals[$row['old_record_type']])) {
                        $reusableIds[$row['reference_id']] = true;
                    }
                    $row['old_series_id'] ??= $inaugural[$row['old_record_type']] ?? null;
                }
                $mapping = $row + [
                    'record_type' => $type, 'new_sequence_number' => $number,
                    'new_reference' => self::format($proposal, $number),
                ];
                hash_update($hash, serialize($mapping));
                if ($spool !== null) {
                    $line = json_encode($mapping, JSON_THROW_ON_ERROR) . "\n";
                    if (fwrite($spool, $line) !== strlen($line)) {
                        throw new RuntimeException('Unable to stage the complete reset mapping.');
                    }
                } elseif ($count >= $offset && count($mappings) < 100) {
                    $mappings[] = $mapping;
                }
                ++$count;
                ++$number;
            }
            $typeCount = $number - $proposal['start_number'];
            $stats[$type] = [
                'count' => $typeCount, 'capacity' => $capacity, 'remaining' => $capacity - $typeCount, 'next' => $number,
                'first' => $typeCount === 0 ? null : self::format($proposal, $proposal['start_number']),
                'last' => $typeCount === 0 ? null : self::format($proposal, $number - 1),
                'next_reference' => self::format($proposal, $number),
            ];
        }
        foreach ($proposals as $type => $proposal) {
            SeriesNamespace::assertAvailable($db, $proposal, $current[$type], 'reset_numbering', true, $proposals, $reusableIds);
        }

        hash_update($hash, serialize([$current, $stats]));
        return ['current' => $current, 'stats' => $stats, 'mappings' => $mappings, 'count' => $count,
            'old_ids' => $oldIds, 'digest' => hash_final($hash)];
    }

    private static function nativeType(string $type): array
    {
        return match ($type) {
            'incident' => [Ticket::class, Ticket::INCIDENT_TYPE],
            'request' => [Ticket::class, Ticket::DEMAND_TYPE],
            'change' => [Change::class, null],
            'problem' => [Problem::class, null],
            default => throw new InvalidArgumentException('Invalid record type.'),
        };
    }

    private static function lockNativeRecords(DBmysql $db, array $types): void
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
            do {
                $rows = $db->doQuery("SELECT id FROM `$table` FORCE INDEX (PRIMARY)"
                    . " WHERE id > $last ORDER BY id LIMIT $limit FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
                if ($rows !== []) {
                    $last = (int) end($rows)['id'];
                }
            } while (count($rows) === $limit);
        }
    }

    private static function eligibleRecords(DBmysql $db, string $type): iterable
    {
        [$class, $ticketType] = self::nativeType($type);
        $table = $class::getTable();
        $where = 'n.is_deleted = 0';
        // GLPI stores ITIL templates separately. Honour the template flag where present.
        if ($db->fieldExists($table, 'is_template')) {
            $where .= ' AND n.is_template = 0';
        }
        if ($ticketType !== null) {
            $where .= " AND n.type = $ticketType";
        }
        $references = StorageSchema::REFERENCES;
        $last = 0;
        $limit = self::CHUNK;
        do {
            $rows = $db->doQuery("SELECT n.id AS items_id, '$class' AS itemtype, r.id AS reference_id,"
                . ' r.record_type AS old_record_type, r.series_id AS old_series_id, r.sequence_number AS old_sequence_number,'
                . ' r.reference AS old_reference, r.date_creation AS old_date_creation, r.date_mod AS old_date_mod'
                . " FROM `$table` n LEFT JOIN `$references` r ON r.itemtype = '$class' AND r.items_id = n.id"
                . " WHERE n.id > $last AND $where ORDER BY n.id LIMIT $limit")->fetch_all(MYSQLI_ASSOC);
            foreach ($rows as $row) {
                $last = (int) $row['items_id'];
                yield $row;
            }
        } while (count($rows) === $limit);
    }

    private static function format(array $proposal, int $number): string
    {
        return ReferenceFormatter::format($proposal['prefix'], $number, $proposal['digits']);
    }

    private static function writeMapping(DBmysql $db, string $auditId, array $mapping, int|string $seriesId): void
    {
        $reference = [
            'record_type' => $mapping['record_type'], 'itemtype' => $mapping['itemtype'], 'items_id' => $mapping['items_id'],
            'sequence_number' => $mapping['new_sequence_number'], 'reference' => $mapping['new_reference'],
            'series_id' => $seriesId,
        ];
        if ($mapping['reference_id'] !== null) {
            $reference += [
                'id' => $mapping['reference_id'], 'date_creation' => $mapping['old_date_creation'],
                'date_mod' => date('Y-m-d H:i:s'),
            ];
        }
        unset($mapping['reference_id']);
        if (!$db->insert(StorageSchema::REFERENCES, $reference) || !$db->insert(StorageSchema::RESET_MAPPINGS, $mapping + [
            'audit_id' => $auditId, 'new_series_id' => $seriesId,
        ])) {
            throw new RuntimeException('Unable to save reassigned references and their audit mapping.');
        }
    }
}
