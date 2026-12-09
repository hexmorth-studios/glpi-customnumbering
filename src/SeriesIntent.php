<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use Auth;
use Session;

final class SeriesIntent
{
    public const KEY = 'customnumbering_series_intent';
    private const LIFETIME = 180;

    public static function supportsPassword(): bool
    {
        return defined('GLPI_DISABLE_REAUTH') && GLPI_DISABLE_REAUTH === false
            && ($_SESSION['glpiauthtype'] ?? null) === Auth::DB_GLPI;
    }

    public static function binding(string $action, string $type, string $revision): ?array
    {
        if (!self::supportsPassword() || session_status() !== PHP_SESSION_ACTIVE || session_id() === '') {
            return null;
        }

        return [
            'actor' => (int) Session::getLoginUserID(),
            'profile' => (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0),
            'session' => hash('sha256', session_id()),
            'action' => $action,
            'type' => $type,
            'revision' => $revision,
        ];
    }

    public static function prepare(array $binding, array $proposal, string $reason): array
    {
        return [
            'id' => bin2hex(random_bytes(32)), 'binding' => $binding, 'proposal' => $proposal,
            'reason' => $reason, 'expires' => time() + self::LIFETIME, 'state' => 'prepared',
        ];
    }

    public static function matches(array $intent, mixed $id, string $state): bool
    {
        $binding = $intent['binding'];
        return is_string($id) && hash_equals($intent['id'], $id)
            && $intent['state'] === $state && $intent['expires'] > time()
            && $binding === self::binding($binding['action'], $binding['type'], $binding['revision']);
    }
}
