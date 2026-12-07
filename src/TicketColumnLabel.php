<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Validate and resolve native ITIL reference column labels.
 *
 * Label changes never alter references or numbering sequences.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class TicketColumnLabel
{
    public const DEFAULT_LABEL = 'Ticket #';

    private const CONTEXT = 'plugin:customnumbering';

    public const CONFIG_KEY = 'ticket_column_label';

    public static function validate(string $value): string
    {
        $label = trim($value);

        // One to forty Unicode characters. Plain-text labels
        // only: no markup, controls, newlines or HTML syntax.
        if (
            preg_match(
                '/\A[\p{L}\p{N}][\p{L}\p{N} ._#\/()&+\-:]{0,39}\z/u',
                $label
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'Reference column label must contain 1 to 40 ' .
                'valid plain-text characters and begin with ' .
                'a letter or number.'
            );
        }

        return $label;
    }

    public static function current(): string
    {
        // Preserve the existing GLPI-031 API.
        return self::currentFor('Ticket');
    }

    public static function currentFor(string $itemType): string
    {
        [$key, $default] = match ($itemType) {
            'Ticket' => [self::CONFIG_KEY, self::DEFAULT_LABEL],
            'Change' => ['change_column_label', 'Change #'],
            'Problem' => ['problem_column_label', 'Problem #'],
            default => throw new InvalidArgumentException(
                'Unsupported reference column type.'
            ),
        };

        try {
            global $DB;
            require_once __DIR__ . '/StorageSchema.php';

            if ($DB instanceof DBmysql && StorageSchema::isReady($DB)) {
                $row = $DB->request(['FROM' => StorageSchema::SETTINGS, 'WHERE' => ['name' => $key]])->current();
                $configured = $row['value'] ?? null;
            } else {
                $values = \Config::getConfigurationValues(self::CONTEXT);
                $configured = $values[$key] ?? null;
            }

            if (!is_string($configured) || $configured === '') {
                return $default;
            }

            return self::validate($configured);

        } catch (Throwable $error) {
            // Display configuration must never break GLPI lists.
            return $default;
        }
    }

    public static function saveAll(DBmysql $db, array $values, int $actor): void
    {
        require_once __DIR__ . '/StorageSchema.php';
        StorageSchema::requireReady($db);

        if ($actor < 1 || count($values) !== count(StorageSchema::LABELS)) {
            throw new InvalidArgumentException('Invalid reference column settings.');
        }
        $labels = [];
        foreach (StorageSchema::LABELS as $name => $_default) {
            $labels[$name] = self::validate($values[$name] ?? '');
        }

        $settings = StorageSchema::SETTINGS;
        $db->beginTransaction();
        try {
            $before = [];
            $after = [];
            foreach ($labels as $name => $value) {
                $row = $db->doQuery("SELECT value FROM `$settings` WHERE name = '$name' FOR UPDATE")->fetch_assoc();
                if ($row === null) {
                    throw new RuntimeException('Reference column settings are unavailable.');
                }
                if ($row['value'] === $value) {
                    continue;
                }
                if (!$db->update($settings, ['value' => $value], ['name' => $name])) {
                    throw new RuntimeException('Reference column names could not be saved.');
                }
                $before[$name] = $row['value'];
                $after[$name] = $value;
            }
            if ($after !== [] && !$db->insert(StorageSchema::AUDIT, [
                'actor_id' => $actor,
                'action' => 'update_column_labels',
                'value_before' => json_encode($before, JSON_THROW_ON_ERROR),
                'value_after' => json_encode($after, JSON_THROW_ON_ERROR),
                'outcome' => 'success',
                'affected_count' => count($after),
            ])) {
                throw new RuntimeException('Reference column audit event could not be saved.');
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
