<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use RuntimeException;
use Throwable;

/**
 * Database persistence for administrator numbering settings.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class ConfigurationStore
{
    private const CONFIG_TABLE =
        'glpi_plugin_customnumbering_configs';

    private const SEQUENCE_TABLE =
        'glpi_plugin_customnumbering_sequences';

    private const REFERENCE_TABLE =
        'glpi_plugin_customnumbering_references';

    public static function save(
        DBmysql $db,
        string $recordType,
        string $prefix,
        string $digits,
        string $startNumber,
        bool $enabled,
        string $minGlpiId = '1',
        ?string $mode = null,
        ?int $actor = null
    ): void {
        $config = ConfigurationValidator::validate(
            $recordType,
            $prefix,
            $digits,
            $startNumber,
            $enabled,
            $minGlpiId
        );

        $type = $config['record_type'];

        self::withNamespaceTransaction($db, static function () use ($db, $type, $config, $mode, $actor): void {
            // Lock existing rows to serialize updates.
            $oldSequence = self::lockRow(
                $db,
                self::SEQUENCE_TABLE,
                $type
            );

            $oldConfig = self::lockRow(
                $db,
                self::CONFIG_TABLE,
                $type
            );

            $seriesId = $oldConfig['active_series_id'] ?? null;
            if ($oldConfig !== null && array_key_exists('active_series_id', $oldConfig) && $seriesId === null) {
                throw new RuntimeException('Numbering series is unavailable.');
            }
            $referenceScope = $seriesId === null ? ['record_type' => $type] : [
                'OR' => [
                    ['series_id' => $seriesId],
                    ['series_id' => null, 'record_type' => $type],
                ],
            ];
            if ($seriesId !== null) {
                $series = $db->request(['FROM' => StorageSchema::SERIES, 'WHERE' => ['id' => $seriesId]])->current();
                if (($series['inaugural_type'] ?? null) === null) {
                    $referenceScope = ['series_id' => $seriesId];
                }
            }
            $hasReferences = $db->request([
                'FROM' => self::REFERENCE_TABLE, 'WHERE' => $referenceScope, 'LIMIT' => 1,
            ])->current() !== null;
            if ($seriesId !== null) {
                $hasReferences = $hasReferences || $db->request([
                    'FROM' => StorageSchema::OPERATIONS,
                    'WHERE' => ['series_id' => $seriesId, 'NOT' => ['confirmed_at' => null]],
                    'LIMIT' => 1,
                ])->current() !== null;
            }

            if ($mode !== null) {
                if ($seriesId === null || !in_array($mode, StorageSchema::MODES, true)) {
                    throw new \InvalidArgumentException('Invalid numbering mode or unavailable series.');
                }
                if ($hasReferences && $mode !== $oldConfig['numbering_mode']) {
                    throw new RuntimeException('Numbering mode is locked after allocation or reservation.');
                }
                $config['numbering_mode'] = $mode;
            }

            // Enforce permanent numbering settings protection
            // after the first assigned reference.
            // This check runs inside the locked save transaction.
            ConfigurationLockPolicy::assertAllowed(
                $oldConfig,
                $config,
                $hasReferences
            );

            // Resolve the counter before checking which references the saved configuration could issue.
            $next = CounterPolicy::resolveNext(
                $oldConfig,
                $oldSequence,
                $hasReferences,
                $config['start_number'],
                $config['digits']
            );

            if ($seriesId === null) {
                if ($config['is_enabled'] === 1) {
                    ConfigurationConflictPolicy::assertCompatible($config, $db->request([
                        'FROM' => self::CONFIG_TABLE,
                    ]));
                }
            } else {
                $namespaceChanged = (string) $config['prefix'] !== (string) $oldConfig['prefix']
                    || (int) $config['digits'] !== (int) $oldConfig['digits']
                    || (int) $config['start_number'] !== (int) $oldConfig['start_number'];
                $enabling = $config['is_enabled'] === 1 && !(bool) $oldConfig['is_enabled'];
                if ($namespaceChanged || ($enabling && $next < 10 ** $config['digits'])) {
                    require_once __DIR__ . '/SeriesNamespace.php';
                    $range = $config;
                    if (!$namespaceChanged) {
                        $range['start_number'] = $next;
                    }
                    SeriesNamespace::assertAvailable($db, $range, $oldConfig, $namespaceChanged ? 'configuration' : 'enable', false);
                }
            }

            if ($oldConfig === null) {
                require_once __DIR__ . '/StorageSchema.php';
                if (StorageSchema::isReady($db)) {
                    throw new RuntimeException('Numbering series is unavailable.');
                }
                // First-time configuration in the beta schema.
                $success = $db->insert(
                    self::CONFIG_TABLE,
                    $config
                );

                if ($success === false) {
                    throw new RuntimeException(
                        'Could not create numbering configuration.'
                    );
                }

                $success = $db->insert(
                    self::SEQUENCE_TABLE,
                    [
                        'record_type' => $type,
                        'next_number' => $next,
                    ]
                );

                if ($success === false) {
                    throw new RuntimeException(
                        'Could not create numbering sequence.'
                    );
                }
            } else {
                // Preserve the existing counter unless
                // CounterPolicy permits changing its start.
                $values = $config;
                unset($values['record_type']);

                $changed = array_filter($values, static fn ($value, $key) =>
                    (string) $value !== (string) $oldConfig[$key], ARRAY_FILTER_USE_BOTH);
                if ($seriesId !== null && $changed !== []) {
                    $revision = (int) $oldConfig['config_revision'];
                    if ($revision < 1 || $revision === PHP_INT_MAX) {
                        throw new RuntimeException('Numbering configuration revision is unavailable.');
                    }
                    $values['config_revision'] = $revision + 1;
                    $seriesValues = array_intersect_key($changed, array_flip(['prefix', 'digits', 'start_number', 'min_glpi_id']));
                    if (isset($changed['numbering_mode'])) {
                        $seriesValues['mode'] = $changed['numbering_mode'];
                    }
                    if ($seriesValues !== [] && !$db->update(StorageSchema::SERIES, $seriesValues, ['id' => $seriesId])) {
                        throw new RuntimeException('Could not update active numbering series.');
                    }
                    if ($actor !== null) {
                        require_once __DIR__ . '/AuditLog.php';
                        AuditLog::configuration($db, $actor, $type, $oldConfig, $changed);
                    }
                }

                if ($db->update(
                    self::CONFIG_TABLE,
                    $values,
                    ['id' => $oldConfig['id']]
                ) === false) {
                    throw new RuntimeException(
                        'Could not update numbering configuration.'
                    );
                }

                if ($db->update(
                    self::SEQUENCE_TABLE,
                    ['next_number' => $next],
                    ['id' => $oldSequence['id']]
                ) === false) {
                    throw new RuntimeException(
                        'Could not update numbering sequence.'
                    );
                }
            }

            if ($seriesId !== null && (bool) $oldConfig['is_enabled'] && $config['is_enabled'] === 0) {
                require_once __DIR__ . '/HistoricalWorker.php';
                HistoricalWorker::pauseWhenDisabled($db, $type, $actor);
            }
        });
    }

    public static function withNamespaceTransaction(DBmysql $db, callable $write, bool $repeatableRead = false): void
    {
        self::assertNoActiveTransaction($db);
        self::acquireTypeLock($db, 'global');
        try {
            if ($repeatableRead) {
                $db->doQuery('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }
            $db->beginTransaction();
            try {
                $write();
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        } finally {
            self::releaseTypeLock($db, 'global');
        }
    }

    /**
     * Reject saves inside an existing transaction.
     */
    private static function assertNoActiveTransaction(
        DBmysql $db
    ): void {
        $statement = $db->prepare(
            'SELECT @@in_transaction AS active'
        );

        if ($statement === false) {
            throw new RuntimeException(
                'Cannot inspect transaction state.'
            );
        }

        try {
            if (!$statement->execute()) {
                throw new RuntimeException(
                    'Transaction state query failed.'
                );
            }

            $result = $statement->get_result();

            if ($result === false) {
                throw new RuntimeException(
                    'Cannot read transaction state.'
                );
            }

            $row = $result->fetch_assoc();
            $result->free();

            if (!is_array($row) ||
                !array_key_exists('active', $row)) {
                throw new RuntimeException(
                    'Transaction state unavailable.'
                );
            }

            if ((string) $row['active'] !== '0') {
                throw new RuntimeException(
                    'Configuration save requires no active transaction.'
                );
            }
        } finally {
            $statement->close();
        }
    }

    private static function acquireTypeLock(
        DBmysql $db,
        string $type
    ): void {
        $name = 'glpi_customnumbering_config_' . $type;

        $statement = $db->prepare(
            'SELECT GET_LOCK(?, 5) AS obtained'
        );

        try {
            $statement->bind_param('s', $name);
            $statement->execute();

            $result = $statement->get_result();

            if ($result === false) {
                throw new RuntimeException(
                    'Cannot inspect configuration lock.'
                );
            }

            $row = $result->fetch_assoc();
            $result->free();

            if ((int) ($row['obtained'] ?? 0) !== 1) {
                throw new RuntimeException(
                    'Configuration is busy. Please retry.'
                );
            }
        } finally {
            $statement->close();
        }
    }

    private static function releaseTypeLock(
        DBmysql $db,
        string $type
    ): void {
        $name = 'glpi_customnumbering_config_' . $type;

        $statement = $db->prepare(
            'SELECT RELEASE_LOCK(?) AS released'
        );

        try {
            $statement->bind_param('s', $name);
            $statement->execute();

            $result = $statement->get_result();

            if ($result === false) {
                throw new RuntimeException(
                    'Cannot inspect configuration lock release.'
                );
            }

            $row = $result->fetch_assoc();
            $result->free();

            if ((int) ($row['released'] ?? 0) !== 1) {
                throw new RuntimeException(
                    'Configuration lock release failed.'
                );
            }
        } finally {
            $statement->close();
        }
    }

    /**
     * Read and lock an existing row within a transaction.
     */
    public static function lockRow(
        DBmysql $db,
        string $table,
        string $type
    ): ?array {
        if (!in_array(
            $table,
            [self::CONFIG_TABLE, self::SEQUENCE_TABLE],
            true
        )) {
            throw new RuntimeException(
                'Unsupported numbering table.'
            );
        }

        $statement = $db->prepare(
            "SELECT * FROM `{$table}` " .
            'WHERE `record_type` = ? FOR UPDATE'
        );

        try {
            $statement->bind_param('s', $type);
            $statement->execute();

            $result = $statement->get_result();

            if (!$result instanceof \mysqli_result) {
                throw new RuntimeException(
                    'Could not read numbering configuration.'
                );
            }

            $row = $result->fetch_assoc();
            $result->free();

            return $row;
        } finally {
            $statement->close();
        }
    }
}
