<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use Config;
use DBConnection;
use DBmysql;
use RuntimeException;
use Throwable;

final class StorageMigration
{
    private const TABLES = [
        'schema' => <<<'SQL'
            `id` TINYINT UNSIGNED NOT NULL,
            `version` INT UNSIGNED NOT NULL,
            `phase` VARCHAR(16) NOT NULL,
            `origin` VARCHAR(8) NOT NULL,
            PRIMARY KEY (`id`)
            SQL,
        'series' => <<<'SQL'
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `record_type` VARCHAR(20) NOT NULL,
            `inaugural_type` VARCHAR(20) DEFAULT NULL,
            `prefix` VARCHAR(128) NOT NULL,
            `digits` TINYINT UNSIGNED NOT NULL,
            `start_number` BIGINT UNSIGNED NOT NULL,
            `min_glpi_id` BIGINT UNSIGNED NOT NULL,
            `mode` VARCHAR(24) NOT NULL,
            `date_creation` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `date_mod` TIMESTAMP NULL DEFAULT NULL,
            `retired_at` TIMESTAMP NULL DEFAULT NULL,
            `retired_next_number` BIGINT UNSIGNED DEFAULT NULL,
            `legacy_backfill_available` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_inaugural_type` (`inaugural_type`),
            KEY `by_type` (`record_type`, `id`)
            SQL,
        'settings' => <<<'SQL'
            `name` VARCHAR(64) NOT NULL,
            `value` TEXT DEFAULT NULL,
            PRIMARY KEY (`name`)
            SQL,
        'operations' => <<<'SQL'
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `record_type` VARCHAR(20) NOT NULL,
            `series_id` BIGINT UNSIGNED NOT NULL,
            `config_revision` BIGINT UNSIGNED NOT NULL,
            `actor_id` BIGINT UNSIGNED NOT NULL,
            `status` VARCHAR(16) NOT NULL,
            `active_record_type` VARCHAR(20) DEFAULT NULL,
            `selection` JSON NOT NULL,
            `upper_items_id` BIGINT UNSIGNED NOT NULL,
            `sealed_at` TIMESTAMP NULL DEFAULT NULL,
            `confirmed_at` TIMESTAMP NULL DEFAULT NULL,
            `reserved_from` BIGINT UNSIGNED DEFAULT NULL,
            `reserved_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `committed_ordinal` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `reason` TEXT DEFAULT NULL,
            `failure_code` VARCHAR(64) DEFAULT NULL,
            `date_creation` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `date_mod` TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_active_type` (`active_record_type`),
            KEY `by_series` (`series_id`, `id`),
            KEY `by_type` (`record_type`, `id`),
            CHECK (`status` IN ('preview','pending','running','paused','completed','cancelled','failed')),
            CHECK (
                (`status` IN ('pending','running','paused','failed')
                    AND `active_record_type` IS NOT NULL AND `active_record_type` = `record_type`
                    AND `confirmed_at` IS NOT NULL)
                OR (`status` IN ('preview','completed','cancelled') AND `active_record_type` IS NULL)
            ),
            CHECK (
                (`confirmed_at` IS NULL AND `reserved_from` IS NULL AND `reserved_count` = 0)
                OR (`confirmed_at` IS NOT NULL AND `sealed_at` IS NOT NULL
                    AND `reserved_from` IS NOT NULL AND `reserved_from` > 0 AND `reserved_count` > 0)
            )
            SQL,
        'candidates' => <<<'SQL'
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `operation_id` BIGINT UNSIGNED NOT NULL,
            `ordinal` BIGINT UNSIGNED NOT NULL,
            `itemtype` VARCHAR(255) NOT NULL,
            `items_id` BIGINT UNSIGNED NOT NULL,
            `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
            `outcome_code` VARCHAR(64) DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_ordinal` (`operation_id`, `ordinal`),
            UNIQUE KEY `uniq_candidate` (`operation_id`, `itemtype`, `items_id`),
            KEY `by_status` (`operation_id`, `status`),
            CHECK (`status` IN ('pending','assigned','skipped'))
            SQL,
        'reset_mappings' => <<<'SQL'
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `audit_id` BIGINT UNSIGNED NOT NULL,
            `record_type` VARCHAR(20) NOT NULL,
            `itemtype` VARCHAR(255) NOT NULL,
            `items_id` BIGINT UNSIGNED NOT NULL,
            `old_record_type` VARCHAR(20) DEFAULT NULL,
            `old_series_id` BIGINT UNSIGNED DEFAULT NULL,
            `old_sequence_number` BIGINT UNSIGNED DEFAULT NULL,
            `old_reference` VARCHAR(191) DEFAULT NULL,
            `old_date_creation` TIMESTAMP NULL DEFAULT NULL,
            `old_date_mod` TIMESTAMP NULL DEFAULT NULL,
            `new_series_id` BIGINT UNSIGNED NOT NULL,
            `new_sequence_number` BIGINT UNSIGNED NOT NULL,
            `new_reference` VARCHAR(191) NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_mapping` (`audit_id`, `itemtype`, `items_id`),
            KEY `by_audit` (`audit_id`, `id`)
            SQL,
        'audit' => <<<'SQL'
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `date_creation` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `date_mod` TIMESTAMP NULL DEFAULT NULL,
            `actor_id` BIGINT UNSIGNED NOT NULL,
            `action` VARCHAR(64) NOT NULL,
            `record_type` VARCHAR(20) DEFAULT NULL,
            `value_before` JSON DEFAULT NULL,
            `value_after` JSON DEFAULT NULL,
            `reason` TEXT DEFAULT NULL,
            `outcome` VARCHAR(24) NOT NULL,
            `failure_code` VARCHAR(64) DEFAULT NULL,
            `affected_count` BIGINT UNSIGNED DEFAULT NULL,
            `operation_id` BIGINT UNSIGNED DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `by_date` (`date_creation`, `id`),
            KEY `by_actor` (`actor_id`, `date_creation`, `id`),
            KEY `by_type_action` (`record_type`, `action`, `date_creation`, `id`),
            KEY `by_operation` (`operation_id`, `id`)
            SQL,
    ];

    private const COLUMNS = [
        StorageSchema::CONFIGS => [
            'active_series_id' => 'BIGINT UNSIGNED DEFAULT NULL',
            'numbering_mode' => "VARCHAR(24) NOT NULL DEFAULT 'advanced'",
            'config_revision' => 'BIGINT UNSIGNED NOT NULL DEFAULT 1',
        ],
        StorageSchema::REFERENCES => [
            'series_id' => 'BIGINT UNSIGNED DEFAULT NULL',
        ],
    ];

    public static function run(DBmysql $db, callable $installLegacy): bool
    {
        $lock = 'cn_schema_' . substr(hash('sha256', (string) $db->dbdefault), 0, 40);
        if ($db->isReplica() || (int) $db->doQuery('SELECT @@in_transaction')->fetch_row()[0] !== 0
            || (int) $db->doQuery("SELECT GET_LOCK('$lock', 5)")->fetch_row()[0] !== 1) {
            throw new RuntimeException('Custom Numbering migration requires an idle primary and an exclusive lock.');
        }

        try {
            return self::migrate($db, $installLegacy);
        } finally {
            $db->doQuery("SELECT RELEASE_LOCK('$lock')");
        }
    }

    private static function migrate(DBmysql $db, callable $installLegacy): bool
    {
        $legacy = [StorageSchema::CONFIGS, StorageSchema::SEQUENCES, StorageSchema::REFERENCES];
        $present = array_filter($legacy, static fn ($table) => $db->tableExists($table, false));

        if (!$db->tableExists(StorageSchema::TABLE, false) && !in_array(count($present), [0, 3], true)) {
            throw new RuntimeException('Partial beta schema requires manual recovery.');
        }

        $thisVersion = StorageSchema::VERSION;
        self::createTable($db, 'schema');
        $states = iterator_to_array($db->request(['FROM' => StorageSchema::TABLE, 'LIMIT' => 2]), false);
        $state = $states[0] ?? null;
        if ($state === null) {
            if (!in_array(count($present), [0, 3], true)) {
                throw new RuntimeException('Unclassified partial Custom Numbering schema.');
            }
            foreach (array_slice(array_keys(self::TABLES), 1) as $suffix) {
                if ($db->tableExists(StorageSchema::PREFIX . $suffix, false)) {
                    throw new RuntimeException('Unjournaled Custom Numbering storage exists.');
                }
            }
            foreach (self::COLUMNS as $table => $fields) {
                foreach (array_keys($fields) as $field) {
                    if ($db->tableExists($table, false) && $db->fieldExists($table, $field, false)) {
                        throw new RuntimeException('Unjournaled Custom Numbering columns exist.');
                    }
                }
            }
            $fresh = $present === [] || array_reduce(
                $present,
                static fn ($empty, $table) => $empty && $db->request(['FROM' => $table, 'LIMIT' => 1])->current() === null,
                true
            );
            $state = ['id' => 1, 'version' => 0, 'phase' => 'legacy', 'origin' => $fresh ? 'fresh' : 'beta'];
            self::written($db->insert(StorageSchema::TABLE, $state));
        }

        $phase = $state['phase'];
        $version = (string) $state['version'];
        if (count($states) > 1 || (string) $state['id'] !== '1'
            || !in_array($state['origin'], ['fresh', 'beta'], true)
            || !(($version === '0' && in_array($phase, ['legacy', 'ddl'], true))
                || (in_array($version, ['1', (string) $thisVersion], true) && $phase === 'ready'))) {
            throw new RuntimeException('Unsupported Custom Numbering migration checkpoint.');
        }

        if ($phase === 'legacy') {
            if ($state['origin'] === 'beta' && count($present) !== 3) {
                throw new RuntimeException('Beta upgrade source is incomplete.');
            }
            if ($state['origin'] === 'fresh' && count($present) !== 3) {
                foreach ($present as $table) {
                    if ($db->request(['FROM' => $table, 'LIMIT' => 1])->current() !== null) {
                        throw new RuntimeException('Fresh bootstrap has unexpectedly populated legacy data.');
                    }
                }
            }
            self::written($installLegacy($state['origin'] === 'fresh'));
            self::written($db->update(StorageSchema::TABLE, ['phase' => 'ddl'], ['id' => 1]));
        }

        foreach (array_slice(array_keys(self::TABLES), 1) as $suffix) {
            if ($suffix !== 'reset_mappings') {
                self::createTable($db, $suffix, $phase !== 'ready');
            }
        }

        foreach (self::COLUMNS as $table => $fields) {
            foreach ($fields as $field => $definition) {
                if ($phase !== 'ready' && !$db->fieldExists($table, $field, false)) {
                    $db->doQuery("ALTER TABLE `$table` ADD COLUMN `$field` $definition");
                }
                self::assertColumn(self::columns($db, $table), $field, $definition);
            }
        }

        $refs = StorageSchema::REFERENCES;
        self::assertIndex($db, $refs, 'uniq_item', ['itemtype', 'items_id'], true);
        self::assertIndex($db, $refs, 'uniq_reference', ['reference'], true);
        self::assertIndex($db, StorageSchema::CONFIGS, 'uniq_record_type', ['record_type'], true);
        self::assertIndex($db, StorageSchema::SEQUENCES, 'uniq_record_type', ['record_type'], true);
        if ($phase !== 'ready' && self::index($db, $refs, 'by_series_type') === []) {
            $db->doQuery("ALTER TABLE `$refs` ADD INDEX `by_series_type` (`series_id`, `record_type`), ALGORITHM=INPLACE, LOCK=NONE");
        }
        self::assertIndex($db, $refs, 'by_series_type', ['series_id', 'record_type'], false);

        // Publish version 2 only after the additive table is present and validated.
        // An interrupted install at version 1 can safely validate the same empty table on retry.
        self::createTable($db, 'reset_mappings', $version !== (string) $thisVersion);
        if ($version !== (string) $thisVersion && $db->request([
            'FROM' => StorageSchema::RESET_MAPPINGS, 'LIMIT' => 1,
        ])->current() !== null) {
            throw new RuntimeException('Unexpected reset history before the version 2 checkpoint.');
        }

        if ($phase === 'ready') {
            self::validatePointers($db);
            if ($version !== (string) $thisVersion) {
                self::written($db->update(StorageSchema::TABLE, ['version' => $thisVersion], ['id' => 1]));
            }
            return true;
        }

        $db->beginTransaction();
        try {
            self::import($db, $state['origin'] === 'beta');
            self::validatePointers($db);
            self::written($db->update(StorageSchema::TABLE, ['phase' => 'ready', 'version' => $thisVersion], ['id' => 1]));
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }

        return true;
    }

    private static function import(DBmysql $db, bool $beta): void
    {
        foreach ([StorageSchema::SERIES, StorageSchema::SETTINGS, StorageSchema::OPERATIONS, StorageSchema::CANDIDATES, StorageSchema::AUDIT] as $table) {
            if ($db->request(['FROM' => $table, 'LIMIT' => 1])->current() !== null) {
                throw new RuntimeException('Unexpected data before Custom Numbering import.');
            }
        }

        $references = StorageSchema::REFERENCES;
        $legacyRanges = [];
        foreach ($db->doQuery(<<<SQL
            SELECT record_type, MIN(sequence_number) AS first_number, MAX(sequence_number) AS last_number,
                COUNT(series_id) AS attributed
            FROM `$references` GROUP BY record_type
            SQL) as $range) {
            if (!$beta || !in_array($range['record_type'], StorageSchema::TYPES, true) || (int) $range['attributed'] !== 0) {
                throw new RuntimeException('Unexpected reference attribution in the beta migration source.');
            }
            $legacyRanges[$range['record_type']] = $range;
        }

        $mode = $beta ? StorageSchema::ADVANCED : StorageSchema::NEW_ONLY;
        foreach (StorageSchema::TYPES as $type) {
            $where = ['record_type' => $type];
            $config = $db->request(['FROM' => StorageSchema::CONFIGS, 'WHERE' => $where])->current();
            $sequence = $db->request(['FROM' => StorageSchema::SEQUENCES, 'WHERE' => $where])->current();
            if ($config === null || $sequence === null || $config['active_series_id'] !== null
                || SeriesStatistics::capacity($config, $sequence) === null) {
                throw new RuntimeException('Invalid protected configuration or counter during Custom Numbering import.');
            }
            $range = $legacyRanges[$type] ?? null;
            if ($range !== null && ((int) $range['first_number'] < (int) $config['start_number']
                || (int) $range['last_number'] >= (int) $sequence['next_number'])) {
                throw new RuntimeException('Issued beta references are outside the protected counter range.');
            }
            self::written($db->insert(StorageSchema::SERIES, [
                'record_type' => $type, 'inaugural_type' => $type, 'mode' => $mode,
                'legacy_backfill_available' => (int) $beta,
            ] + array_intersect_key($config, array_flip(['prefix', 'digits', 'start_number', 'min_glpi_id']))));
            self::written($db->update(StorageSchema::CONFIGS, [
                'active_series_id' => $db->insertId(), 'numbering_mode' => $mode,
            ], $where));
        }

        $labels = Config::getConfigurationValues('plugin:customnumbering', array_keys(StorageSchema::LABELS));
        foreach (StorageSchema::LABELS as $name => $_default) {
            self::written($db->insert(StorageSchema::SETTINGS, ['name' => $name, 'value' => $labels[$name] ?? null]));
        }
    }

    private static function validatePointers(DBmysql $db): void
    {
        foreach (StorageSchema::TYPES as $type) {
            $where = ['record_type' => $type];
            $config = $db->request(['FROM' => StorageSchema::CONFIGS, 'WHERE' => $where])->current();
            $sequence = $db->request(['FROM' => StorageSchema::SEQUENCES, 'WHERE' => $where])->current();
            $series = isset($config['active_series_id']) ? $db->request([
                'FROM' => StorageSchema::SERIES, 'WHERE' => ['id' => $config['active_series_id']] + $where,
            ])->current() : null;
            if ($series === null || $series['retired_at'] !== null || $config['numbering_mode'] !== $series['mode']
                || !in_array($series['mode'], StorageSchema::MODES, true)
                || $sequence === null || SeriesStatistics::capacity($config, $sequence) === null) {
                throw new RuntimeException('Custom Numbering active series integrity check failed.');
            }
            foreach (['prefix', 'digits', 'start_number', 'min_glpi_id'] as $field) {
                if ((string) $config[$field] !== (string) $series[$field]) {
                    throw new RuntimeException('Active series settings differ from the protected configuration.');
                }
            }
        }
        foreach (array_keys(StorageSchema::LABELS) as $name) {
            if ($db->request(['FROM' => StorageSchema::SETTINGS, 'WHERE' => ['name' => $name]])->current() === null) {
                throw new RuntimeException('Missing migrated reference label.');
            }
        }
    }

    private static function createTable(DBmysql $db, string $suffix, bool $create = true): void
    {
        $table = StorageSchema::PREFIX . $suffix;
        $definition = self::TABLES[$suffix];
        if (!$db->tableExists($table, false) && $create) {
            $charset = DBConnection::getDefaultCharset();
            $collation = DBConnection::getDefaultCollation();
            $db->doQuery("CREATE TABLE `$table` ($definition) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation");
        }
        $columns = self::columns($db, $table);
        preg_match_all('/^\s*`(\w+)`\s+([^\n]+?)(?:,)?$/m', $definition, $fields, PREG_SET_ORDER);
        foreach ($fields as [, $field, $sql]) {
            self::assertColumn($columns, $field, $sql);
        }
        preg_match_all('/^\s*(PRIMARY KEY|UNIQUE KEY `\w+`|KEY `\w+`) \(([^)]+)\)/m', $definition, $keys, PREG_SET_ORDER);
        foreach ($keys as [, $key, $parts]) {
            $name = $key === 'PRIMARY KEY' ? 'PRIMARY' : explode('`', $key)[1];
            self::assertIndex($db, $table, $name, explode(', ', str_replace('`', '', $parts)), !str_starts_with($key, 'KEY'));
        }
    }

    private static function columns(DBmysql $db, string $table): array
    {
        $engine = $db->doQuery("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'")->fetch_row();
        if (($engine[0] ?? null) !== 'InnoDB') {
            throw new RuntimeException("Missing or nontransactional Custom Numbering table: $table.");
        }
        $columns = [];
        foreach ($db->doQuery("SHOW COLUMNS FROM `$table`") as $column) {
            $columns[$column['Field']] = $column;
        }
        return $columns;
    }

    private static function assertColumn(array $columns, string $field, string $definition): void
    {
        preg_match('/^(\w+(?:\(\d+\))?(?: UNSIGNED)?)/i', $definition, $match);
        $expected = strtolower($match[1]);
        $column = $columns[$field] ?? [];
        $actual = preg_replace('/^((?:tiny|big)?int)\(\d+\)/', '$1', strtolower($column['Type'] ?? ''));
        $acceptable = $expected === 'json' ? ['json', 'longtext'] : [$expected];
        if (!in_array($actual, $acceptable, true)
            || ($column['Null'] ?? null) !== (str_contains($definition, 'NOT NULL') ? 'NO' : 'YES')) {
            throw new RuntimeException("Unexpected Custom Numbering column: $field.");
        }
    }

    private static function index(DBmysql $db, string $table, string $key): array
    {
        return $db->doQuery("SHOW INDEX FROM `$table` WHERE Key_name = '$key'")->fetch_all(MYSQLI_ASSOC);
    }

    private static function assertIndex(DBmysql $db, string $table, string $key, array $columns, bool $unique): void
    {
        $rows = self::index($db, $table, $key);
        usort($rows, static fn ($a, $b) => $a['Seq_in_index'] <=> $b['Seq_in_index']);
        if (array_column($rows, 'Column_name') !== $columns
            || array_filter($rows, static fn ($row) => (bool) $row['Non_unique'] === $unique || $row['Sub_part'] !== null)) {
            throw new RuntimeException("Unexpected Custom Numbering index: $key.");
        }
    }

    private static function written(bool $result): void
    {
        if (!$result) {
            throw new RuntimeException('Custom Numbering migration could not persist its current step.');
        }
    }
}
