<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use Glpi\Exception\Http\AccessDeniedHttpException;
use InvalidArgumentException;
use RuntimeException;
use Session;

final class SeriesOperation
{
    public const ACTIONS = [
        'reset_numbering' => 'Reset Numbering',
        'start_new_series' => 'Start New Series',
    ];

    public static function proposal(array $input, array $current): array
    {
        foreach (['prefix', 'digits', 'start_number', 'numbering_mode'] as $field) {
            if (!is_string($input[$field] ?? null)) {
                throw new InvalidArgumentException('Enter the proposed numbering settings.');
            }
        }
        $mode = $input['numbering_mode'];
        if (!in_array($mode, StorageSchema::MODES, true)) {
            throw new InvalidArgumentException('Select a numbering mode.');
        }
        $minimum = $mode === StorageSchema::ADVANCED ? ($input['min_glpi_id'] ?? null) : (string) $current['min_glpi_id'];
        if (!is_string($minimum)) {
            throw new InvalidArgumentException('Enter the minimum native GLPI ID for Advanced mode.');
        }
        return ConfigurationValidator::validate($current['record_type'], $input['prefix'], $input['digits'],
            $input['start_number'], (bool) $current['is_enabled'], $minimum) + ['numbering_mode' => $mode];
    }

    public static function current(DBmysql $db, string $type): array
    {
        StorageSchema::requireReady($db);
        if (!in_array($type, StorageSchema::TYPES, true)) {
            throw new InvalidArgumentException('Select a record type.');
        }
        $configs = StorageSchema::CONFIGS;
        $sequences = StorageSchema::SEQUENCES;
        $series = StorageSchema::SERIES;
        $references = StorageSchema::REFERENCES;
        $operations = StorageSchema::OPERATIONS;
        $row = $db->doQuery(<<<SQL
            SELECT c.*, q.next_number, q.id AS sequence_id, s.legacy_backfill_available,
                (EXISTS(SELECT 1 FROM $references r WHERE r.series_id = s.id)
                    OR EXISTS(SELECT 1 FROM $references r WHERE r.series_id IS NULL
                        AND r.record_type = s.inaugural_type)) AS has_references,
                EXISTS(SELECT 1 FROM $operations o WHERE o.series_id = s.id AND o.confirmed_at IS NOT NULL) AS has_reservations,
                EXISTS(SELECT 1 FROM $operations o WHERE o.active_record_type = c.record_type) AS historical_outstanding
            FROM $configs c
            JOIN $sequences q ON q.record_type = c.record_type
            JOIN $series s ON s.id = c.active_series_id AND s.record_type = c.record_type
            WHERE c.record_type = '$type' AND s.retired_at IS NULL AND s.mode = c.numbering_mode
                AND BINARY s.prefix = BINARY c.prefix AND s.digits = c.digits AND s.start_number = c.start_number
                AND s.min_glpi_id = c.min_glpi_id
            SQL)->fetch_assoc();
        if ($row === null || SeriesStatistics::capacity($row, $row) === null) {
            throw new InvalidArgumentException('The current numbering series could not be verified.');
        }
        return $row;
    }

    public static function revision(array $current): string
    {
        return hash('sha256', serialize($current));
    }

    public static function review(DBmysql $db, string $action, array $current, array $proposal): bool
    {
        if ($action !== 'start_new_series') {
            throw new InvalidArgumentException('Select Start New Series for this review.');
        }
        if ($current['historical_outstanding']) {
            throw new InvalidArgumentException('A confirmed historical operation is still outstanding for this record type.');
        }
        SeriesNamespace::assertAvailable($db, $proposal, $current, $action, true);
        return true;
    }

    public static function execute(DBmysql $db, array $intent): void
    {
        ConfigurationStore::withNamespaceTransaction($db, static function () use ($db, $intent): void {
            $binding = $intent['binding'];
            $type = $binding['type'];
            // Live allocations take one of these same locks first. Holding all four makes the
            // cross-type namespace check and the selected counter switch a single observation.
            foreach (StorageSchema::TYPES as $lockedType) {
                if (ConfigurationStore::lockRow($db, StorageSchema::SEQUENCES, $lockedType) === null) {
                    throw new RuntimeException('A numbering sequence is unavailable.');
                }
            }
            ConfigurationStore::lockRow($db, StorageSchema::CONFIGS, $type);

            if (!AdminAccess::canManageSeries($db, true)
                || !SeriesIntent::matches($intent, $intent['id'], 'verified')) {
                throw new AccessDeniedHttpException();
            }
            $current = self::current($db, $type);
            if (!hash_equals($binding['revision'], self::revision($current))) {
                throw new InvalidArgumentException('Numbering changed after review. Review the latest configuration and try again.');
            }
            $proposal = $intent['proposal'];
            self::review($db, $binding['action'], $current, $proposal);
            $values = self::replace($db, $current, $proposal, $proposal['start_number']);
            AuditLog::series($db, (int) Session::getLoginUserID(), $binding['action'], $type, $intent['reason'],
                $current, $values);
        });
    }

    public static function replace(DBmysql $db, array $current, array $proposal, int $next): array
    {
        $revision = filter_var($current['config_revision'], FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX - 1]]);
        if ($revision === false) {
            throw new RuntimeException('Numbering configuration revision is unavailable.');
        }
        $seriesValues = [
            'prefix' => $proposal['prefix'], 'digits' => $proposal['digits'],
            'start_number' => $proposal['start_number'], 'min_glpi_id' => $proposal['min_glpi_id'],
            'mode' => $proposal['numbering_mode'], 'record_type' => $proposal['record_type'],
        ];
        if (!$db->update(StorageSchema::SERIES, [
            'retired_at' => date('Y-m-d H:i:s'),
            'retired_next_number' => $current['next_number'],
        ], ['id' => $current['active_series_id']]) || !$db->insert(StorageSchema::SERIES, $seriesValues)) {
            throw new RuntimeException('Unable to replace the numbering series.');
        }
        $values = $proposal;
        unset($values['record_type']);
        $values += ['active_series_id' => $db->insertId(), 'config_revision' => $revision + 1];
        if (!$db->update(StorageSchema::CONFIGS, $values, ['id' => $current['id']])
            || !$db->update(StorageSchema::SEQUENCES, ['next_number' => $next], ['id' => $current['sequence_id']])) {
            throw new RuntimeException('Unable to switch the numbering configuration and counter.');
        }
        return $values + ['next_number' => $next];
    }
}
