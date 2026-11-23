<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use InvalidArgumentException;
use RuntimeException;

/**
 * Protect numbering settings after the first assignment.
 *
 * Existing references are never rewritten.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class ConfigurationLockPolicy
{
    public static function assertAllowed(
        ?array $existing,
        array $candidate,
        bool $hasReferences
    ): void {
        if (!$hasReferences) {
            return;
        }

        if ($existing === null) {
            throw new RuntimeException(
                'Numbering history exists without configuration.'
            );
        }

        $protectedFields = [
            'prefix' => 'Prefix',
            'digits' => 'Number width',
            'start_number' => 'Initial sequence number',
            'min_glpi_id' => 'Start from GLPI ID',
        ];

        foreach ($protectedFields as $field => $label) {
            if (!array_key_exists($field, $candidate)) {
                throw new InvalidArgumentException(
                    "Missing protected setting: {$label}."
                );
            }

            // Existing v1 configurations predate the new
            // threshold field. Their original threshold is 1.
            if ($field === 'min_glpi_id') {
                $oldValue = $existing[$field] ?? 1;
            } else {
                if (!array_key_exists($field, $existing)) {
                    throw new RuntimeException(
                        "Stored configuration missing: {$label}."
                    );
                }

                $oldValue = $existing[$field];
            }

            if ((string) $oldValue !==
                (string) $candidate[$field]) {
                throw new InvalidArgumentException(
                    "{$label} is locked after the first reference."
                );
            }
        }

        // is_enabled is deliberately not protected.
    }
}
