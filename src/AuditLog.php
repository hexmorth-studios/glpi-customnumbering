<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use RuntimeException;
use Throwable;

final class AuditLog
{
    public const ACTIONS = [
        'historical_reserved' => 'Historical numbering reserved',
        'historical_batch' => 'Historical numbering batch committed',
        'historical_paused' => 'Historical numbering paused',
        'historical_resumed' => 'Historical numbering resumed',
        'historical_cancelled' => 'Historical numbering cancelled',
        'historical_failed' => 'Historical numbering batch failed',
        'historical_numbering' => 'Historical numbering rejected',
        'reset_numbering' => 'Reset Numbering',
        'start_new_series' => 'Start New Series',
        'update_configuration' => 'Configuration changed',
        'change_mode' => 'Numbering mode changed',
        'enable' => 'Numbering enabled',
        'disable' => 'Numbering disabled',
        'update_column_labels' => 'Column labels changed',
        'configuration_rejected' => 'Configuration rejected',
        'column_labels_rejected' => 'Column labels rejected',
        'access_denied' => 'Access denied',
    ];
    private const CONFIG_FIELDS = ['prefix', 'digits', 'start_number', 'min_glpi_id', 'is_enabled', 'numbering_mode'];

    public static function configuration(DBmysql $db, int $actor, string $type, array $before, array $changed): void
    {
        foreach ([
            'change_mode' => ['numbering_mode'],
            ($changed['is_enabled'] ?? 0) ? 'enable' : 'disable' => ['is_enabled'],
            'update_configuration' => array_diff(self::CONFIG_FIELDS, ['numbering_mode', 'is_enabled']),
        ] as $action => $fields) {
            $after = array_intersect_key($changed, array_flip($fields));
            if ($after === []) {
                continue;
            }
            $dbRow = [
                'actor_id' => $actor, 'action' => $action, 'record_type' => $type,
                'value_before' => json_encode(array_intersect_key($before, $after), JSON_THROW_ON_ERROR),
                'value_after' => json_encode($after, JSON_THROW_ON_ERROR),
                'outcome' => 'success', 'affected_count' => 1,
            ];
            if (!$db->insert(StorageSchema::AUDIT, $dbRow)) {
                throw new RuntimeException('Unable to write configuration audit event.');
            }
        }
    }

    public static function series(
        DBmysql $db, int $actor, string $action, string $type, string $reason, array $before, array $after
    ): void {
        $fields = array_fill_keys([...self::CONFIG_FIELDS, 'active_series_id', 'next_number', 'config_revision'], true);
        if (!$db->insert(StorageSchema::AUDIT, [
            'actor_id' => $actor, 'action' => $action, 'record_type' => $type, 'reason' => $reason,
            'value_before' => json_encode(array_intersect_key($before, $fields), JSON_THROW_ON_ERROR),
            'value_after' => json_encode(array_intersect_key($after, $fields), JSON_THROW_ON_ERROR),
            'outcome' => 'success', 'affected_count' => 1,
        ])) {
            throw new RuntimeException('Unable to write series audit event.');
        }
    }

    public static function reset(
        DBmysql $db, array $intent, array $before, array $after, int $count, array $stats
    ): string {
        $fields = array_fill_keys([...self::CONFIG_FIELDS, 'active_series_id', 'next_number', 'config_revision'], true);
        $settings = static fn (array $row): array => array_intersect_key($row, $fields);
        $results = array_map($settings, $after);
        foreach ($stats as $type => $stat) {
            $results[$type]['excluded_reclassified'] = $stat['excluded_reclassified'];
            if ($stat['excluded_reclassified'] > 0) {
                $results[$type]['exclusion_reason'] = BulkReset::RECLASSIFIED_EXCLUSION_REASON;
            }
        }
        if (!$db->insert(StorageSchema::AUDIT, [
            'actor_id' => $intent['binding']['actor'], 'action' => 'reset_numbering',
            'record_type' => count($after) === 1 ? array_key_first($after) : null,
            'reason' => $intent['reason'], 'outcome' => 'success', 'affected_count' => $count,
            'value_before' => json_encode(array_map($settings, $before), JSON_THROW_ON_ERROR),
            'value_after' => json_encode($results, JSON_THROW_ON_ERROR),
        ])) {
            throw new RuntimeException('Unable to write the Reset Numbering audit event.');
        }
        return (string) $db->insertId();
    }

    public static function historical(
        DBmysql $db, string $action, string $type, string $job, int $actor, int $count,
        array $before, array $after, ?string $reason = null, ?string $code = null
    ): void {
        if (!$db->insert(StorageSchema::AUDIT, [
            'actor_id' => $actor, 'action' => $action, 'record_type' => $type, 'operation_id' => $job,
            'affected_count' => $count, 'reason' => $reason, 'failure_code' => $code,
            'value_before' => json_encode($before, JSON_THROW_ON_ERROR),
            'value_after' => json_encode($after, JSON_THROW_ON_ERROR),
            'outcome' => $action === 'historical_failed' ? 'failed' : 'success',
        ])) {
            throw new RuntimeException('Unable to record the historical numbering event.');
        }
    }

    public static function rejection(
        DBmysql $db, int $actor, ?string $type, string $action, string $code, bool $failed = false
    ): void
    {
        if ($actor < 1) {
            return;
        }
        try {
            StorageSchema::requireReady($db);
            if (!$db->insert(StorageSchema::AUDIT, [
                'actor_id' => $actor, 'action' => $action, 'record_type' => $type,
                'outcome' => match (true) {
                    $failed => 'failed',
                    $action === 'access_denied' => 'denied',
                    default => 'rejected',
                },
                'failure_code' => $code,
                'affected_count' => 0,
            ])) {
                throw new RuntimeException('Unable to write rejection audit event.');
            }
        } catch (Throwable) {
            \Toolbox::logInFile('php-errors', 'Custom Numbering could not record an administrative rejection.' . PHP_EOL);
        }
    }
}
