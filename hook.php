<?php

/**
 * Custom Numbering — database installation hooks.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

function plugin_customnumbering_install(): bool
{
    global $DB;

    foreach (['StorageSchema.php', 'SeriesStatistics.php', 'TransactionState.php', 'StorageMigration.php'] as $file) {
        require_once __DIR__ . '/src/' . $file;
    }

    \GlpiPlugin\Customnumbering\StorageMigration::run($DB, plugin_customnumbering_install_legacy(...));
    require_once __DIR__ . '/src/AdminAccess.php';
    \GlpiPlugin\Customnumbering\AdminAccess::install($DB);

    $worker = \GlpiPlugin\Customnumbering\HistoricalWorker::class;
    $action = $worker::ACTION;
    $task = new CronTask();
    if (!$task->getFromDBbyName($worker, $action)
        && !CronTask::register($worker, $action, MINUTE_TIMESTAMP, ['mode' => CronTask::MODE_EXTERNAL])) {
        throw new RuntimeException('Unable to register the Historical Numbering automatic action.');
    }

    return true;
}

function plugin_customnumbering_install_legacy(bool $resumeFresh): bool
{
    global $DB;

    // Only fully absent or fully present schemas are supported.
    // A journalled, empty fresh installation may resume its additive DDL.
    $managedTables = [
        'glpi_plugin_customnumbering_configs',
        'glpi_plugin_customnumbering_sequences',
        'glpi_plugin_customnumbering_references',
    ];

    $presentCount = 0;

    foreach ($managedTables as $table) {
        if ($DB->tableExists($table, false)) {
            $presentCount++;
        }
    }

    if (!$resumeFresh && $presentCount !== 0 && $presentCount !== 3) {
        throw new RuntimeException(
            'Incomplete Custom Numbering schema; ' .
            'manual investigation required.'
        );
    }

    $defaultPrefixes = [
        'incident' => 'INC-',
        'request' => 'REQ-',
        'change' => 'CHG-',
        'problem' => 'PRB-',
    ];

    $seedDefaults = $presentCount < 3;

    if ($presentCount === 3) {
        // Check pre-existing structure before any migration.
        $requiredFields = [
            'glpi_plugin_customnumbering_configs' => [
                'id', 'record_type', 'prefix', 'digits',
                'start_number', 'is_enabled',
            ],
            'glpi_plugin_customnumbering_sequences' => [
                'id', 'record_type', 'next_number',
            ],
            'glpi_plugin_customnumbering_references' => [
                'id', 'itemtype', 'items_id', 'record_type',
                'sequence_number', 'reference', 'date_creation',
            ],
        ];

        foreach ($requiredFields as $table => $fields) {
            foreach ($fields as $field) {
                if (!$DB->fieldExists($table, $field, false)) {
                    throw new RuntimeException(
                        "Required schema field missing: {$table}.{$field}"
                    );
                }
            }
        }

        // Never silently initialise a partially populated
        // installation or recreate an issued-reference counter.
        $configs = [];
        $sequences = [];

        foreach ($DB->request([
            'FROM' => 'glpi_plugin_customnumbering_configs',
        ]) as $row) {
            $type = (string) $row['record_type'];

            if (
                !array_key_exists($type, $defaultPrefixes) ||
                isset($configs[$type])
            ) {
                throw new RuntimeException(
                    'Unsupported or duplicate configuration type.'
                );
            }

            $configs[$type] = true;
        }

        foreach ($DB->request([
            'FROM' => 'glpi_plugin_customnumbering_sequences',
        ]) as $row) {
            $type = (string) $row['record_type'];

            if (
                !array_key_exists($type, $defaultPrefixes) ||
                isset($sequences[$type])
            ) {
                throw new RuntimeException(
                    'Unsupported or duplicate sequence type.'
                );
            }

            $sequences[$type] = true;
        }

        $hasReferences = $DB->request([
            'FROM' => 'glpi_plugin_customnumbering_references',
            'LIMIT' => 1,
        ])->current() !== null;

        if (
            count($configs) === 0 &&
            count($sequences) === 0 &&
            !$hasReferences
        ) {
            // Recover only a completely empty installation.
            $seedDefaults = true;
        } else {
            if (
                count($configs) !== 4 ||
                count($sequences) !== 4
            ) {
                throw new RuntimeException(
                    'Incomplete existing configuration or sequence; ' .
                    'automatic repair refused.'
                );
            }

            foreach ($defaultPrefixes as $type => $_prefix) {
                if (
                    !isset($configs[$type]) ||
                    !isset($sequences[$type])
                ) {
                    throw new RuntimeException(
                        "Missing protected numbering pair: {$type}"
                    );
                }
            }
        }
    }

    // GLPI Migration supports full SQL definitions for fields.
    $migration = new Migration(102);

    $charset = DBConnection::getDefaultCharset();
    $collation = DBConnection::getDefaultCollation();

    $tables = [
        'glpi_plugin_customnumbering_configs' => <<<SQL
CREATE TABLE `glpi_plugin_customnumbering_configs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `record_type` VARCHAR(20) NOT NULL,
    `prefix` VARCHAR(128) NOT NULL,
    `digits` TINYINT UNSIGNED NOT NULL,
    `start_number` BIGINT UNSIGNED NOT NULL,
    `min_glpi_id` BIGINT UNSIGNED NOT NULL DEFAULT 1,
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_record_type` (`record_type`)
) ENGINE=InnoDB
  DEFAULT CHARSET={$charset}
  COLLATE={$collation}
  ROW_FORMAT=DYNAMIC
SQL,

        'glpi_plugin_customnumbering_sequences' => <<<SQL
CREATE TABLE `glpi_plugin_customnumbering_sequences` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `record_type` VARCHAR(20) NOT NULL,
    `next_number` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_record_type` (`record_type`)
) ENGINE=InnoDB
  DEFAULT CHARSET={$charset}
  COLLATE={$collation}
  ROW_FORMAT=DYNAMIC
SQL,

        'glpi_plugin_customnumbering_references' => <<<SQL
CREATE TABLE `glpi_plugin_customnumbering_references` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `itemtype` VARCHAR(255) NOT NULL,
    `items_id` BIGINT UNSIGNED NOT NULL,
    `record_type` VARCHAR(20) NOT NULL,
    `sequence_number` BIGINT UNSIGNED NOT NULL,
    `reference` VARCHAR(191) NOT NULL,
    `date_creation` TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_item` (`itemtype`, `items_id`),
    UNIQUE KEY `uniq_reference` (`reference`)
) ENGINE=InnoDB
  DEFAULT CHARSET={$charset}
  COLLATE={$collation}
  ROW_FORMAT=DYNAMIC
SQL,
    ];

    foreach ($tables as $table => $sql) {
        if ($DB->tableExists($table)) {
            continue;
        }

        if (!$DB->doQuery($sql)) {
            throw new RuntimeException(
                "Failed creating plugin table: {$table}"
            );
        }
    }

    // Upgrade earlier installations that predate GLPI-030.
    // addField() skips the column if it is already present.
    $migration->addField(
        'glpi_plugin_customnumbering_configs',
        'min_glpi_id',
        'BIGINT UNSIGNED NOT NULL DEFAULT 1',
        ['after' => 'start_number']
    );

    // GLPI 12 expects date_mod to accompany date_creation.
    // Issued references are immutable, so date_mod remains NULL.
    // Preserve historical creation dates while using GLPI 12
    // compatible TIMESTAMP storage.
    $referenceTable = 'glpi_plugin_customnumbering_references';

    $creationResult = $DB->doQuery(
        "SHOW COLUMNS FROM `{$referenceTable}` LIKE 'date_creation'"
    );

    if ($creationResult === false) {
        throw new RuntimeException(
            'Could not inspect existing date_creation field.'
        );
    }

    $creationColumn = $creationResult->fetch_assoc();
    $creationResult->free();

    $creationType = strtolower(
        (string) ($creationColumn['Type'] ?? '')
    );

    // MySQL labels the same automatic default explicitly. Continue rejecting update expressions.
    $creationDefaultExtras = ['', 'DEFAULT_GENERATED'];
    $creationDefault = strtolower(
        (string) ($creationColumn['Default'] ?? '')
    );

    if (
        !in_array(
            $creationType,
            ['datetime', 'timestamp'],
            true
        ) ||
        ($creationColumn['Null'] ?? '') !== 'NO' ||
        !in_array(
            $creationDefault,
            ['current_timestamp', 'current_timestamp()'],
            true
        ) ||
        !in_array(trim((string) ($creationColumn['Extra'] ?? '')), $creationDefaultExtras, true)
    ) {
        throw new RuntimeException(
            'Unexpected date_creation definition; manual review required.'
        );
    }

    if ($creationType === 'datetime') {
        // Interpret legacy dates in the current database session
        // timezone. Refuse unsafe conversions instead of changing
        // historical dates to fit the TIMESTAMP range.
        $rangeResult = $DB->doQuery(
            "SELECT COUNT(*) AS invalid_dates
             FROM `{$referenceTable}`
             WHERE UNIX_TIMESTAMP(`date_creation`) IS NULL
                OR UNIX_TIMESTAMP(`date_creation`) < 1
                OR UNIX_TIMESTAMP(`date_creation`) > 2147483647
                OR FROM_UNIXTIME(
                    UNIX_TIMESTAMP(`date_creation`)
                ) IS NULL
                OR FROM_UNIXTIME(
                    UNIX_TIMESTAMP(`date_creation`)
                ) <> `date_creation`"
        );

        if ($rangeResult === false) {
            throw new RuntimeException(
                'Could not validate historical creation dates.'
            );
        }

        $rangeRow = $rangeResult->fetch_assoc();
        $rangeResult->free();

        if (
            !isset($rangeRow['invalid_dates']) ||
            (int) $rangeRow['invalid_dates'] !== 0
        ) {
            throw new RuntimeException(
                'Historical creation dates cannot be safely converted; ' .
                'manual review required.'
            );
        }

        $migration->changeField(
            $referenceTable,
            'date_creation',
            'date_creation',
            'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'
        );
    }

    if (!$DB->fieldExists($referenceTable, 'date_mod', false)) {
        $migration->addField(
            $referenceTable,
            'date_mod',
            'TIMESTAMP NULL DEFAULT NULL',
            ['after' => 'date_creation']
        );
    } else {
        $modResult = $DB->doQuery(
            "SHOW COLUMNS FROM `{$referenceTable}` LIKE 'date_mod'"
        );

        if ($modResult === false) {
            throw new RuntimeException(
                'Could not inspect existing date_mod field.'
            );
        }

        $modColumn = $modResult->fetch_assoc();
        $modResult->free();

        if (
            !in_array(
                strtolower((string) ($modColumn['Type'] ?? '')),
                ['timestamp', 'datetime'],
                true
            ) ||
            ($modColumn['Null'] ?? '') !== 'YES'
        ) {
            throw new RuntimeException(
                'Unexpected date_mod definition; manual review required.'
            );
        }
    }

    // Widen the itemtype field only on older installations.
    // Do not rebuild references or modify their item identities.
    $typeResult = $DB->doQuery(
        "SHOW COLUMNS FROM `{$referenceTable}` LIKE 'itemtype'"
    );

    if ($typeResult === false) {
        throw new RuntimeException(
            'Could not inspect existing itemtype field.'
        );
    }

    $typeColumn = $typeResult->fetch_assoc();
    $typeResult->free();

    $currentType = strtolower(
        (string) ($typeColumn['Type'] ?? '')
    );

    if (
        ($typeColumn['Null'] ?? '') !== 'NO' ||
        !in_array(
            $currentType,
            ['varchar(64)', 'varchar(255)'],
            true
        )
    ) {
        throw new RuntimeException(
            'Unexpected itemtype definition; manual review required.'
        );
    }

    if ($currentType === 'varchar(64)') {
        $migration->changeField(
            $referenceTable,
            'itemtype',
            'itemtype',
            'VARCHAR(255) NOT NULL'
        );
    }

    $migration->executeMigration();

    $verifiedCreationResult = $DB->doQuery(
        "SHOW COLUMNS FROM `{$referenceTable}` LIKE 'date_creation'"
    );

    if ($verifiedCreationResult === false) {
        throw new RuntimeException(
            'Could not verify date_creation migration.'
        );
    }

    $verifiedCreation = $verifiedCreationResult->fetch_assoc();
    $verifiedCreationResult->free();

    if (
        strtolower(
            (string) ($verifiedCreation['Type'] ?? '')
        ) !== 'timestamp' ||
        ($verifiedCreation['Null'] ?? '') !== 'NO' ||
        !in_array(
            strtolower(
                (string) ($verifiedCreation['Default'] ?? '')
            ),
            ['current_timestamp', 'current_timestamp()'],
            true
        ) ||
        !in_array(trim((string) ($verifiedCreation['Extra'] ?? '')), $creationDefaultExtras, true)
    ) {
        throw new RuntimeException(
            'Creation timestamp migration did not complete safely.'
        );
    }

    if (!$DB->fieldExists(
        'glpi_plugin_customnumbering_configs',
        'min_glpi_id',
        false
    )) {
        throw new RuntimeException(
            'Minimum GLPI ID migration did not complete.'
        );
    }

    if ($seedDefaults) {
        // Initialise fresh numbering without enabling it.
        // All four configuration/sequence pairs are atomic.
        $DB->beginTransaction();

        try {
            foreach ($defaultPrefixes as $type => $prefix) {
                if ($DB->insert(
                    'glpi_plugin_customnumbering_configs',
                    [
                        'record_type' => $type,
                        'prefix' => $prefix,
                        'digits' => 6,
                        'start_number' => 1,
                        'min_glpi_id' => 1,
                        'is_enabled' => 0,
                    ]
                ) === false) {
                    throw new RuntimeException(
                        "Could not initialise {$type} configuration."
                    );
                }

                if ($DB->insert(
                    'glpi_plugin_customnumbering_sequences',
                    [
                        'record_type' => $type,
                        'next_number' => 1,
                    ]
                ) === false) {
                    throw new RuntimeException(
                        "Could not initialise {$type} counter."
                    );
                }
            }

            $DB->commit();
        } catch (Throwable $error) {
            $DB->rollBack();
            throw $error;
        }
    }

    return true;
}

/**
 * Preserve numbering history on uninstall.
 *
 * Explicit data removal will require a separate,
 * documented administrative operation.
 */
function plugin_customnumbering_uninstall(): bool
{
    return true;
}

/**
 * Post-creation callback.
 *
 * Not registered in setup.php until integration is approved.
 */
function plugin_customnumbering_item_add(CommonDBTM $item): void
{
    global $DB, $PHPLOGGER;

    try {
        $source = __DIR__ . '/src/';

        foreach ([
            'RecordTypeResolver.php',
            'ReferenceFormatter.php',
            'ReferenceAllocator.php',
            'CreationHookHandler.php',
        ] as $file) {
            require_once $source . $file;
        }

        $handler =
            \GlpiPlugin\Customnumbering\CreationHookHandler::class;

        // Ignore unrelated records and templates.
        if ($handler::targetFor($item) === null) {
            return;
        }

        if (!$DB instanceof DBmysql || !$DB->connected) {
            throw new RuntimeException(
                'Custom Numbering database unavailable.'
            );
        }

        require_once $source . 'StorageSchema.php';
        \GlpiPlugin\Customnumbering\StorageSchema::requireReady($DB);
        $handler::handle($item, $DB);

    } catch (Throwable $error) {
        // Keep GLPI's creation workflow available.
        // Unnumbered records will require repair/backfill.
        $message = 'Custom Numbering reference allocation failed';

        $context = [
            'itemtype' => get_class($item),
            'items_id' => (string) $item->getID(),
            'error_class' => get_class($error),
            'error_message' => $error->getMessage(),
        ];

        try {
            if (
                is_object($PHPLOGGER) &&
                is_callable([$PHPLOGGER, 'error'])
            ) {
                $PHPLOGGER->error($message, $context);
                return;
            }
        } catch (Throwable $loggingError) {
            // Fall back to standard PHP error logging.
        }

        error_log(
            $message . ': ' .
            $context['itemtype'] . '#' .
            $context['items_id'] . ' (' .
            $context['error_class'] . ')'
        );
    }
}

/**
 * Native GLPI Ticket search column.
 *
 * Numeric GLPI IDs are preserved.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
function plugin_customnumbering_getAddSearchOptionsNew(
    $itemtype
): array {
    // Change and Problem each have their own GLPI record IDs.
    // The itemtype_item join prevents cross-type ID collisions.
    if ($itemtype === 'Change' || $itemtype === 'Problem') {
        require_once __DIR__ . '/src/TicketColumnLabel.php';

        $label =
            \GlpiPlugin\Customnumbering\TicketColumnLabel::currentFor(
                $itemtype
            );

        return [
            [
                'id' => 950001,
                'table' =>
                    'glpi_plugin_customnumbering_references',
                'field' => 'reference',
                'itemtype' => $itemtype,
                'name' => $label,
                'datatype' => 'string',
                'searchtype' => 'contains',
                'massiveaction' => false,
                'joinparams' => [
                    'jointype' => 'itemtype_item',
                ],
            ],
        ];
    }

    if ($itemtype !== 'Ticket') {
        return [];
    }

    require_once __DIR__ . '/src/TicketColumnLabel.php';

    return [
        [
            'id' => 950001,
            'table' =>
                'glpi_plugin_customnumbering_references',
            'field' => 'reference',
            'itemtype' => 'Ticket',
            'name' =>
                \GlpiPlugin\Customnumbering\TicketColumnLabel::current(),
            'datatype' => 'string',
            'searchtype' => 'contains',
            'massiveaction' => false,
            'joinparams' => [
                'jointype' => 'itemtype_item',
            ],
        ],
    ];
}


/**
 * Order the native reference search option before GLPI selects a result page.
 */
function plugin_customnumbering_addOrderBy($itemtype, $id, $order): string
{
    if ((int) $id !== 950001 || !in_array($itemtype, ['Ticket', 'Change', 'Problem'], true)) {
        return '';
    }

    $direction = $order === 'DESC' ? 'DESC' : 'ASC';
    $reference = "`ITEM_{$itemtype}_950001`";

    // Unnumbered records stay together at the end, ordered by native ID.
    return "$reference IS NULL ASC, $reference $direction, `id` ASC";
}

/**
 * Keep the native numeric fallback even when only the reference column is displayed.
 */
function plugin_customnumbering_giveItem($itemtype, $id, array $data, $column): string
{
    if ((int) $id !== 950001 || !in_array($itemtype, ['Ticket', 'Change', 'Problem'], true)
        || $column !== "{$itemtype}_950001" || Search::$output_type !== Search::HTML_OUTPUT) {
        return '';
    }

    $reference = $data[$column][0]['name'] ?? '';
    $nativeId = (string) ($data['id'] ?? '');
    if (\GlpiPlugin\Customnumbering\ReferenceListState::wasRemoved($itemtype)) {
        // GLPI can still supply a criterion column after its display preference is removed.
        return '<span class="cn-reference-preference-removed">' . htmlescape($reference ?: $nativeId) . '</span>';
    }
    return $reference === '' && preg_match('/\A[1-9][0-9]*\z/', $nativeId) === 1 ? $nativeId : '';
}
