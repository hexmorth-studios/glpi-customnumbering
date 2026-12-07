<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Allocate immutable references using transactional sequence locks.
 *
 * Uses GLPI transaction/savepoint APIs. InnoDB row locks remain
 * held until the outermost transaction commits.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class ReferenceAllocator
{
    private const CONFIG_TABLE =
        'glpi_plugin_customnumbering_configs';

    private const SEQUENCE_TABLE =
        'glpi_plugin_customnumbering_sequences';

    private const REFERENCE_TABLE =
        'glpi_plugin_customnumbering_references';

    public static function allocate(
        DBmysql $db,
        string $recordType,
        string $itemType,
        int $itemId
    ): ?string {
        $expectedItemType = match ($recordType) {
            'incident', 'request' => 'Ticket',
            'change' => 'Change',
            'problem' => 'Problem',
            default => throw new InvalidArgumentException(
                'Unsupported numbering record type.'
            ),
        };

        if ($itemType !== $expectedItemType || $itemId < 1) {
            throw new InvalidArgumentException(
                'Invalid numbering target.'
            );
        }

        $db->beginTransaction();

        try {
            // Match ConfigurationStore's row-lock ordering:
            // sequence first, configuration second.
            $sequence = self::lockByType(
                $db,
                self::SEQUENCE_TABLE,
                $recordType
            );

            $config = self::lockByType(
                $db,
                self::CONFIG_TABLE,
                $recordType
            );

            // Recheck the item under lock: concurrent callbacks
            // must never allocate a second reference to it.
            $assigned = self::lockByItem(
                $db,
                $itemType,
                $itemId
            );

            if ($assigned !== null) {
                $reference = (string) $assigned['reference'];
                $db->commit();
                return $reference;
            }

            if ($sequence === null && $config === null) {
                $db->commit();
                return null;
            }

            if ($sequence === null || $config === null) {
                throw new RuntimeException(
                    'Numbering configuration and sequence are inconsistent.'
                );
            }

            if ((int) $config['is_enabled'] !== 1) {
                $db->commit();
                return null;
            }

            $mode = $config['numbering_mode'] ?? 'advanced';
            if (array_key_exists('numbering_mode', $config) && !in_array($mode, StorageSchema::MODES, true)) {
                throw new RuntimeException('Numbering mode is unavailable.');
            }

            // A record below the configured GLPI ID threshold
            // must not consume a sequence number.
            // Existing references were already checked above.
            if ($mode === 'advanced'
                && !ReferenceEligibilityPolicy::allows(
                $itemId,
                $config['min_glpi_id'] ?? ''
            )) {
                $db->commit();
                return null;
            }

            $number = (int) $sequence['next_number'];

            $reference = ReferenceFormatter::format(
                (string) $config['prefix'],
                $number,
                (int) $config['digits']
            );

            // An exhausted width is detected by the formatter on
            // the next allocation. BIGINT can store the sentinel.
            $next = $number + 1;

            if ($db->update(
                self::SEQUENCE_TABLE,
                ['next_number' => $next],
                ['id' => (int) $sequence['id']]
            ) === false) {
                throw new RuntimeException(
                    'Could not advance the numbering sequence.'
                );
            }

            $attribution = array_key_exists('active_series_id', $config)
                ? ['series_id' => $config['active_series_id']]
                : [];
            if ($attribution !== [] && $attribution['series_id'] === null) {
                throw new RuntimeException('Numbering series is unavailable.');
            }

            if ($db->insert(
                self::REFERENCE_TABLE,
                [
                    'itemtype' => $itemType,
                    'items_id' => $itemId,
                    'record_type' => $recordType,
                    'sequence_number' => $number,
                    'reference' => $reference,
                ] + $attribution
            ) === false) {
                throw new RuntimeException(
                    'Could not store the generated reference.'
                );
            }

            $db->commit();
            return $reference;

        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    private static function lockByType(
        DBmysql $db,
        string $table,
        string $recordType
    ): ?array {
        $statement = $db->prepare(
            "SELECT * FROM `$table` " .
            'WHERE `record_type` = ? FOR UPDATE'
        );

        if ($statement === false) {
            throw new RuntimeException(
                'Could not prepare numbering row lock.'
            );
        }

        try {
            $statement->bind_param('s', $recordType);

            if (!$statement->execute()) {
                throw new RuntimeException(
                    'Could not lock numbering row.'
                );
            }

            $result = $statement->get_result();

            if ($result === false) {
                throw new RuntimeException(
                    'Could not read numbering row.'
                );
            }

            $row = $result->fetch_assoc();
            $result->free();

            return is_array($row) ? $row : null;
        } finally {
            $statement->close();
        }
    }

    private static function lockByItem(
        DBmysql $db,
        string $itemType,
        int $itemId
    ): ?array {
        $statement = $db->prepare(
            'SELECT * FROM `' . self::REFERENCE_TABLE . '` ' .
            'WHERE `itemtype` = ? AND `items_id` = ? FOR UPDATE'
        );

        if ($statement === false) {
            throw new RuntimeException(
                'Could not prepare reference row lock.'
            );
        }

        try {
            $statement->bind_param(
                'si',
                $itemType,
                $itemId
            );

            if (!$statement->execute()) {
                throw new RuntimeException(
                    'Could not lock reference row.'
                );
            }

            $result = $statement->get_result();

            if ($result === false) {
                throw new RuntimeException(
                    'Could not read reference row.'
                );
            }

            $row = $result->fetch_assoc();
            $result->free();

            return is_array($row) ? $row : null;
        } finally {
            $statement->close();
        }
    }
}
