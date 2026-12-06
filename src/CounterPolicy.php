<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use InvalidArgumentException;
use RuntimeException;

/**
 * Protects numbering counters during configuration changes.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class CounterPolicy
{
    public static function resolveNext(
        ?array $existingConfig,
        ?array $existingSequence,
        bool $hasReferences,
        int $requestedStart,
        int $requestedDigits
    ): int {
        if ($requestedDigits < 1 || $requestedDigits > 18) {
            throw new InvalidArgumentException(
                'Invalid number width.'
            );
        }

        self::checkNumber($requestedStart, 'Starting number');

        if (($existingConfig === null) !==
            ($existingSequence === null)) {
            throw new RuntimeException(
                'Configuration and sequence state mismatch.'
            );
        }

        if ($existingConfig === null) {
            if ($hasReferences) {
                throw new RuntimeException(
                    'Unexpected existing reference history.'
                );
            }

            $next = $requestedStart;
        } else {
            $oldStart = self::checkNumber(
                $existingConfig['start_number'] ?? null,
                'Stored starting number'
            );

            $storedNext = $existingSequence['next_number'] ?? null;
            $exhaustedNext = 10 ** $requestedDigits;

            // Preserve the allocator's exhausted counter on locked saves.
            if (
                $hasReferences &&
                $requestedStart === $oldStart &&
                strlen((string) $oldStart) <= $requestedDigits &&
                in_array(
                    $existingConfig['digits'] ?? null,
                    [$requestedDigits, (string) $requestedDigits],
                    true
                ) &&
                is_int($exhaustedNext) &&
                in_array(
                    $storedNext,
                    [$exhaustedNext, (string) $exhaustedNext],
                    true
                )
            ) {
                return $exhaustedNext;
            }

            $next = self::checkNumber($storedNext, 'Stored next number');

            if ($requestedStart !== $oldStart) {
                if ($hasReferences || $next !== $oldStart) {
                    throw new RuntimeException(
                        'Starting number is locked after allocation.'
                    );
                }

                $next = $requestedStart;
            }
        }

        if (strlen((string) $next) > $requestedDigits) {
            throw new InvalidArgumentException(
                'Next number exceeds configured width.'
            );
        }

        return $next;
    }

    private static function checkNumber(
        mixed $value,
        string $name
    ): int {
        if (!is_int($value) && !is_string($value)) {
            throw new InvalidArgumentException(
                "$name is invalid."
            );
        }

        $text = (string) $value;

        if (preg_match('/\A[1-9][0-9]{0,17}\z/D', $text) !== 1) {
            throw new InvalidArgumentException(
                "$name is outside supported range."
            );
        }

        return (int) $text;
    }
}
