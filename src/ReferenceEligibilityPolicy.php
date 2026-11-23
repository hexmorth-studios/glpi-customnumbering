<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use InvalidArgumentException;

/**
 * Determine whether a GLPI record ID is eligible for numbering.
 *
 * This check never changes an existing reference or counter.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class ReferenceEligibilityPolicy
{
    public static function allows(
        int $itemId,
        int|string $minimumId
    ): bool {
        if ($itemId < 1) {
            throw new InvalidArgumentException(
                'GLPI record ID must be positive.'
            );
        }

        $value = (string) $minimumId;

        if (
            preg_match('/\A[1-9][0-9]*\z/D', $value)
            !== 1
        ) {
            throw new InvalidArgumentException(
                'Minimum GLPI ID must be a positive integer.'
            );
        }

        $maximum = (string) PHP_INT_MAX;

        if (
            strlen($value) > strlen($maximum) ||
            (
                strlen($value) === strlen($maximum) &&
                strcmp($value, $maximum) > 0
            )
        ) {
            throw new InvalidArgumentException(
                'Minimum GLPI ID exceeds supported range.'
            );
        }

        return $itemId >= (int) $value;
    }
}
