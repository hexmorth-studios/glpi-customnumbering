<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use Config;
use DBmysql;
use Profile;
use ProfileRight;
use Profile_User;
use Session;
use Throwable;

final class AdminAccess
{
    public const OPERATIONS = 'plugin_customnumbering_operations';
    public const AUDIT = 'plugin_customnumbering_audit';

    public static function url(array $query = []): string
    {
        global $CFG_GLPI;
        return rtrim($CFG_GLPI['root_doc'] ?? '', '/') . '/plugins/customnumbering/front/config.php'
            . ($query === [] ? '' : '?' . http_build_query($query));
    }

    public static function allowed(string $tab): bool
    {
        global $DB;

        if ($tab === 'configuration') {
            return Session::haveRight(Config::$rightname, UPDATE);
        }
        $right = match ($tab) {
            'operations' => self::OPERATIONS,
            'audit' => self::AUDIT,
            default => null,
        };
        $actor = (int) Session::getLoginUserID();
        $profile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        if ($right === null || $actor < 1 || $profile < 1 || isset($_SESSION['impersonator_info'])
            || !Session::haveRight($right, READ)) {
            return false;
        }

        $rights = ProfileRight::getProfileRights($profile, [$right]);
        return ((int) ($rights[$right] ?? 0) & READ) === READ && $DB->request([
            'FROM' => Profile_User::getTable(),
            'WHERE' => ['users_id' => $actor, 'profiles_id' => $profile, 'entities_id' => 0, 'is_recursive' => 1],
            'LIMIT' => 1,
        ])->current() !== null;
    }

    public static function install(DBmysql $db): void
    {
        global $GLPI_CACHE;
        $administrators = array_fill_keys(Profile::getSuperAdminProfilesId(), true);
        $db->beginTransaction();
        try {
            foreach ($db->request(['SELECT' => ['id'], 'FROM' => Profile::getTable()]) as $row) {
                $existing = ProfileRight::getProfileRights($row['id'], [self::OPERATIONS, self::AUDIT]);
                foreach ([self::OPERATIONS, self::AUDIT] as $right) {
                    if (!array_key_exists($right, $existing) && !$db->insert(ProfileRight::getTable(), [
                        'profiles_id' => $row['id'],
                        'name' => $right,
                        'rights' => isset($administrators[$row['id']]) ? READ : 0,
                    ])) {
                        throw new \RuntimeException('Unable to register Custom Numbering profile rights.');
                    }
                }
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }

        $GLPI_CACHE->set('all_possible_rights', []);
    }
}
