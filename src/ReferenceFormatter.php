<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use InvalidArgumentException;

/**
 * Formats references using administrator-defined values.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class ReferenceFormatter
{
    public static function format(
        string $prefix,
        int $sequence,
        int $digits
    ): string {
        // Safe Unicode letters, numbers and separators.
        // Prefix values are supplied by the administrator.
        if (
            preg_match(
                '/\A[\p{L}\p{N}._\/-]{0,32}\z/u',
                $prefix
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'Invalid reference prefix.'
            );
        }

        // Configurable width with technical safety bounds.
        if ($digits < 1 || $digits > 18) {
            throw new InvalidArgumentException(
                'Digits must be between 1 and 18.'
            );
        }

        if ($sequence < 1) {
            throw new InvalidArgumentException(
                'Sequence must be greater than zero.'
            );
        }

        if (strlen((string) $sequence) > $digits) {
            throw new InvalidArgumentException(
                'Sequence exceeds configured digit length.'
            );
        }

        return $prefix . str_pad(
            (string) $sequence,
            $digits,
            '0',
            STR_PAD_LEFT
        );
    }
}
