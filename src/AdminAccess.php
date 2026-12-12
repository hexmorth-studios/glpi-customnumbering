<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use Config;
use DateTimeImmutable;
use DBmysql;
use Profile;
use ProfileRight;
use Profile_User;
use Session;
use Throwable;
use User;

final class AdminAccess
{
    public const OPERATIONS = 'plugin_customnumbering_operations';
    public const MANAGE_SERIES = 'plugin_customnumbering_series';
    public const HISTORICAL = 'plugin_customnumbering_historical';
    public const AUDIT = 'plugin_customnumbering_audit';

    // Match GLPI's account eligibility when checking persisted grants.
    private const ACTIVE_ACCOUNT = 'u.is_active = 1 AND u.is_deleted = 0'
        . ' AND (u.begin_date IS NULL OR u.begin_date < NOW())'
        . ' AND (u.end_date IS NULL OR u.end_date > NOW())';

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
        return ((int) ($rights[$right] ?? 0) & READ) === READ
            && self::hasRootAssignment($DB, $actor, $profile, false);
    }

    public static function seriesUrl(array $query = []): string
    {
        global $CFG_GLPI;
        return rtrim($CFG_GLPI['root_doc'] ?? '', '/') . '/plugins/customnumbering/front/series.php'
            . ($query === [] ? '' : '?' . http_build_query($query));
    }

    public static function canManageSeries(DBmysql $db, bool $lock = false): bool
    {
        $actor = (int) Session::getLoginUserID();
        $profile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        if ($actor < 1 || $profile < 1 || ($_SESSION['glpiactiveprofile']['interface'] ?? null) !== 'central'
            || isset($_SESSION['impersonator_info']) || !Session::haveRight(Config::$rightname, UPDATE)
            || !Session::haveRight(self::MANAGE_SERIES, UPDATE)) {
            return false;
        }

        $right = self::MANAGE_SERIES;
        $rightsTable = ProfileRight::getTable();
        $locking = $lock ? ' FOR UPDATE' : '';
        $rights = [];
        foreach ($db->doQuery("SELECT name, rights FROM $rightsTable WHERE profiles_id = $profile"
            . " AND name IN ('config', '$right')$locking") as $row) {
            $rights[$row['name']] = (int) $row['rights'];
        }
        return (($rights[Config::$rightname] ?? 0) & UPDATE) === UPDATE
            && (($rights[$right] ?? 0) & UPDATE) === UPDATE
            && self::hasRootAssignment($db, $actor, $profile, $lock);
    }

    public static function canRunHistorical(DBmysql $db, bool $lock = false): bool
    {
        $actor = (int) Session::getLoginUserID();
        $profile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        return $actor > 0 && $profile > 0 && Session::getCurrentInterface() === 'central'
            && !isset($_SESSION['impersonator_info']) && Session::haveRight(self::HISTORICAL, UPDATE)
            && Session::haveRight(self::OPERATIONS, READ)
            && self::historicalGrant($db, $actor, $profile, $lock);
    }

    public static function historicalGrant(DBmysql $db, int $actor, int $profile, bool $lock = false): bool
    {
        $historical = self::HISTORICAL;
        $operations = self::OPERATIONS;
        $suffix = $lock ? ' FOR UPDATE' : '';
        $users = User::getTable();
        $profiles = Profile::getTable();
        $rights = ProfileRight::getTable();
        $assignments = Profile_User::getTable();
        return $db->doQuery("SELECT u.id FROM $users u"
            . " JOIN $assignments a ON a.users_id = u.id AND a.profiles_id = $profile"
            . " AND a.entities_id = 0 AND a.is_recursive = 1"
            . " JOIN $profiles p ON p.id = a.profiles_id AND p.interface = 'central'"
            . " JOIN $rights h ON h.profiles_id = p.id AND h.name = '$historical' AND (h.rights & " . UPDATE . ') <> 0'
            . " JOIN $rights o ON o.profiles_id = p.id AND o.name = '$operations' AND (o.rights & " . READ . ') <> 0'
            . " WHERE u.id = $actor AND " . self::ACTIVE_ACCOUNT . " LIMIT 1$suffix")->fetch_row() !== null;
    }

    private static function hasRootAssignment(DBmysql $db, int $actor, int $profile, bool $lock): bool
    {
        $users = User::getTable();
        $assignments = Profile_User::getTable();
        $suffix = $lock ? ' FOR UPDATE' : '';
        return $db->doQuery("SELECT u.id FROM $users u JOIN $assignments a ON a.users_id = u.id"
            . " WHERE u.id = $actor AND a.profiles_id = $profile AND a.entities_id = 0 AND a.is_recursive = 1"
            . ' AND ' . self::ACTIVE_ACCOUNT . " LIMIT 1$suffix")->fetch_row() !== null;
    }

    public static function install(DBmysql $db): void
    {
        global $GLPI_CACHE;
        $administrators = array_fill_keys(Profile::getSuperAdminProfilesId(), true);
        $db->beginTransaction();
        try {
            foreach ($db->request(['SELECT' => ['id'], 'FROM' => Profile::getTable()]) as $row) {
                $profileId = (int) $row['id'];
                $existing = ProfileRight::getProfileRights($profileId, [self::OPERATIONS, self::AUDIT, self::MANAGE_SERIES, self::HISTORICAL]);
                $registered = false;
                foreach ([self::OPERATIONS, self::AUDIT, self::MANAGE_SERIES, self::HISTORICAL] as $right) {
                    if (array_key_exists($right, $existing)) {
                        continue;
                    }
                    if (!$db->insert(ProfileRight::getTable(), [
                        'profiles_id' => $profileId,
                        'name' => $right,
                        'rights' => isset($administrators[$profileId]) ? (in_array($right, [self::MANAGE_SERIES, self::HISTORICAL], true) ? UPDATE : READ) : 0,
                    ])) {
                        throw new \RuntimeException('Unable to register Custom Numbering profile rights.');
                    }
                    $registered = true;
                }

                if ($registered) {
                    $profile = Profile::getById($profileId);
                    if (!$profile instanceof Profile) {
                        throw new \RuntimeException('Unable to load the Custom Numbering profile for refresh.');
                    }
                    $refreshAt = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
                    $previous = $profile->fields['last_rights_update'];
                    // GLPI reloads active profile rights only when this timestamp increases.
                    if ($previous !== null && $previous >= $refreshAt) {
                        $refreshAt = (new DateTimeImmutable($previous))->modify('+1 second')->format('Y-m-d H:i:s');
                    }
                    if (!$profile->update(['id' => $profileId, 'last_rights_update' => $refreshAt])) {
                        throw new \RuntimeException('Unable to refresh Custom Numbering profile rights.');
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
