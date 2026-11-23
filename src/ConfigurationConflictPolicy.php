<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use InvalidArgumentException;

/**
 * Conservative namespace separation for enabled record types.
 *
 * The caller must serialize configuration saves globally
 * before reading the other configurations.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class ConfigurationConflictPolicy
{
    public static function assertCompatible(
        array $candidate,
        iterable $existingConfigurations
    ): void {
        if ((int) $candidate['is_enabled'] !== 1) {
            return;
        }

        $type = (string) $candidate['record_type'];
        $prefix = mb_strtolower(
            (string) $candidate['prefix'],
            'UTF-8'
        );

        foreach ($existingConfigurations as $existing) {
            if (
                (string) $existing['record_type'] === $type ||
                (int) $existing['is_enabled'] !== 1
            ) {
                continue;
            }

            $otherPrefix = mb_strtolower(
                (string) $existing['prefix'],
                'UTF-8'
            );

            if (
                str_starts_with($prefix, $otherPrefix) ||
                str_starts_with($otherPrefix, $prefix)
            ) {
                throw new InvalidArgumentException(
                    'Numbering prefix conflicts with enabled ' .
                    (string) $existing['record_type'] .
                    ' configuration.'
                );
            }
        }
    }
}
