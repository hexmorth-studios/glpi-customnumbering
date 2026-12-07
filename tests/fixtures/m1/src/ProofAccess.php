<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Cnm1proof;

use Auth;
use Config;
use Glpi\Exception\Http\AccessDeniedHttpException;
use ProfileRight;
use Profile_User;
use Session;

final class ProofAccess
{
    public const RIGHTS = [
        'historical' => 'plugin_cnm1proof_historical',
        'rotation' => 'plugin_cnm1proof_rotation',
        'audit' => 'plugin_cnm1proof_audit',
    ];

    public const OPERATIONS = [
        'historical' => 'Historical numbering',
        'rotation' => 'Start new series',
    ];

    public const TYPES = [
        'incident' => 'Incident',
        'request' => 'Request',
        'change' => 'Change',
        'problem' => 'Problem',
    ];

    public static function allowed(string $area): bool
    {
        global $DB;

        $actor = Session::getLoginUserID();
        $profile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        if (!$actor || !$profile || ($_SESSION['glpiactiveprofile']['interface'] ?? '') !== 'central'
            || isset($_SESSION['impersonator_info'])) {
            return false;
        }

        if ($area === 'configuration') {
            return Session::haveRight(Config::$rightname, UPDATE);
        }

        $grant = self::RIGHTS[$area] ?? null;
        $permission = $area === 'audit' ? READ : UPDATE;
        if ($grant === null || !Session::haveRight($grant, $permission)) {
            return false;
        }

        // Check current persisted grants as well as the active GLPI profile.
        $rights = ProfileRight::getProfileRights($profile, [$grant]);
        if (((int) ($rights[$grant] ?? 0) & $permission) !== $permission) {
            return false;
        }

        return count($DB->request([
            'FROM' => Profile_User::getTable(),
            'WHERE' => [
                'users_id' => $actor,
                'profiles_id' => $profile,
                'entities_id' => 0,
                'is_recursive' => 1,
            ],
            'LIMIT' => 1,
        ])) === 1;
    }

    public static function check(string $area): void
    {
        if (!self::allowed($area)) {
            throw new AccessDeniedHttpException();
        }
    }

    public static function supportsPasswordSession(): bool
    {
        return defined('GLPI_DISABLE_REAUTH') && GLPI_DISABLE_REAUTH === false
            && ($_SESSION['glpiauthtype'] ?? null) === Auth::DB_GLPI;
    }

    public static function binding(string $operation, string $type): ?array
    {
        global $DB;

        if (!self::supportsPasswordSession()
            || !isset(self::OPERATIONS[$operation])
            || !isset(self::TYPES[$type]) || !self::allowed($operation)
            || session_id() === '' || session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }

        // Use the existing saved configuration as the revision input for this fixture.
        $config = iterator_to_array($DB->request([
            'FROM' => 'glpi_plugin_customnumbering_configs',
            'WHERE' => ['record_type' => $type],
            'ORDER' => ['id'],
        ]), false);
        if (count($config) !== 1) {
            return null;
        }

        return [
            'actor' => (int) Session::getLoginUserID(),
            'profile' => (int) $_SESSION['glpiactiveprofile']['id'],
            'session' => hash('sha256', session_id()),
            'operation' => $operation,
            'type' => $type,
            'revision' => hash('sha256', serialize($config)),
        ];
    }

    public static function url(string $page): string
    {
        global $CFG_GLPI;

        return rtrim($CFG_GLPI['root_doc'], '/') . '/plugins/cnm1proof/front/' . $page . '.php';
    }
}
