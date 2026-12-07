<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Cnm1proof;

final class OperationIntent
{
    public const KEY = 'cnm1proof_intent';
    public const LIFETIME = 180;

    public static function prepare(array $binding, string $reason, int $now): array
    {
        return [
            'id' => bin2hex(random_bytes(32)),
            'binding' => $binding,
            'reason' => $reason,
            'expires' => $now + self::LIFETIME,
            'state' => 'prepared',
        ];
    }

    public static function matches(
        ?array $intent,
        mixed $id,
        ?array $binding,
        string $state,
        int $now
    ): bool {
        return $intent !== null
            && $binding !== null
            && is_string($id)
            && hash_equals($intent['id'], $id)
            && $intent['binding'] === $binding
            && $intent['state'] === $state
            && $intent['expires'] > $now;
    }

    public static function consume(?array &$intent, mixed $id, ?array $binding, int $now): bool
    {
        if (!self::matches($intent, $id, $binding, 'verified', $now)) {
            return false;
        }

        // The native PHP session is locked across the request. Consume before returning success.
        $intent = null;
        return true;
    }
}
