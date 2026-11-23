<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use InvalidArgumentException;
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
            $values = \Config::getConfigurationValues(
                self::CONTEXT
            );

            if (!is_array($values)) {
                return $default;
            }

            $configured = $values[$key] ?? null;

            if (!is_string($configured) || $configured === '') {
                return $default;
            }

            return self::validate($configured);

        } catch (Throwable $error) {
            // Display configuration must never break GLPI lists.
            return $default;
        }
    }
}
