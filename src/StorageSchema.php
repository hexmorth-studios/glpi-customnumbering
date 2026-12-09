<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use RuntimeException;

final class StorageSchema
{
    public const VERSION = 2;
    public const PREFIX = 'glpi_plugin_customnumbering_';
    public const TABLE = self::PREFIX . 'schema';
    public const CONFIGS = self::PREFIX . 'configs';
    public const SEQUENCES = self::PREFIX . 'sequences';
    public const REFERENCES = self::PREFIX . 'references';
    public const SERIES = self::PREFIX . 'series';
    public const SETTINGS = self::PREFIX . 'settings';
    public const OPERATIONS = self::PREFIX . 'operations';
    public const CANDIDATES = self::PREFIX . 'candidates';
    public const RESET_MAPPINGS = self::PREFIX . 'reset_mappings';
    public const AUDIT = self::PREFIX . 'audit';
    public const LABELS = [
        'ticket_column_label' => 'Ticket #',
        'change_column_label' => 'Change #',
        'problem_column_label' => 'Problem #',
    ];
    public const TYPES = ['incident', 'request', 'change', 'problem'];
    public const NEW_ONLY = 'new_only';
    public const ADVANCED = 'advanced';
    public const MODES = ['include_existing', self::NEW_ONLY, self::ADVANCED];

    public static function isReady(DBmysql $db): bool
    {
        if (!$db->tableExists(self::TABLE)) {
            return false;
        }

        $row = $db->request(['FROM' => self::TABLE, 'WHERE' => ['id' => 1]])->current();
        return (string) ($row['version'] ?? '') === (string) self::VERSION
            && ($row['phase'] ?? null) === 'ready';
    }

    public static function requireReady(DBmysql $db): void
    {
        if (!self::isReady($db)) {
            throw new RuntimeException('Custom Numbering schema is not ready.');
        }
    }
}
