<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use InvalidArgumentException;

/**
 * Validates administrator-defined numbering settings.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class ConfigurationValidator
{
    public const RECORD_TYPES = [
        'incident',
        'request',
        'change',
        'problem',
    ];

    public static function validate(
        string $recordType,
        string $prefix,
        string $digits,
        string $startNumber,
        bool $enabled,
        string $minGlpiId = '1'
    ): array {
        if (!in_array($recordType, self::RECORD_TYPES, true)) {
            throw new InvalidArgumentException(
                'Unsupported record type.'
            );
        }

        // Accept decimal widths from 1 through 18.
        if (!preg_match('/\A(?:[1-9]|1[0-8])\z/D', $digits)) {
            throw new InvalidArgumentException(
                'Invalid number of digits.'
            );
        }

        // Positive decimal integer, maximum 18 digits.
        if (!preg_match('/\A[1-9][0-9]{0,17}\z/D', $startNumber)) {
            throw new InvalidArgumentException(
                'Invalid starting number.'
            );
        }

        // GLPI record IDs must fit a positive PHP integer.
        // Reject leading zeros, zero and out-of-range values.
        $maximumId = (string) PHP_INT_MAX;

        if (
            preg_match('/\A[1-9][0-9]*\z/D', $minGlpiId) !== 1 ||
            strlen($minGlpiId) > strlen($maximumId) ||
            (
                strlen($minGlpiId) === strlen($maximumId) &&
                strcmp($minGlpiId, $maximumId) > 0
            )
        ) {
            throw new InvalidArgumentException(
                'Start from GLPI ID must be a positive supported integer.'
            );
        }

        $width = (int) $digits;
        $start = (int) $startNumber;

        // Reuse the formatter's validation rules.
        ReferenceFormatter::format(
            $prefix,
            $start,
            $width
        );

        return [
            'record_type'  => $recordType,
            'prefix'       => $prefix,
            'digits'       => $width,
            'start_number' => $start,
            'min_glpi_id'  => (int) $minGlpiId,
            'is_enabled'   => $enabled ? 1 : 0,
        ];
    }
}
