<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DisplayPreference;
use Session;

final class ReferenceListState
{
    private const REFERENCE = 950001;
    private const NATIVE_ID = 2;
    private const SESSION_KEY = 'customnumbering_reference_preferences';

    private static ?string $removedFor = null;

    public static function restoreNativeSort(): void
    {
        global $kernel, $CFG_GLPI;

        if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !Session::getLoginUserID()) {
            return;
        }

        $root = rtrim($CFG_GLPI['root_doc'] ?? '', '/');
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $type = match ($path) {
            "$root/front/ticket.php" => 'Ticket',
            "$root/front/change.php" => 'Change',
            "$root/front/problem.php" => 'Problem',
            "$root/ajax/search.php" => ($_GET['action'] ?? null) === 'display_results' ? ($_GET['itemtype'] ?? null) : null,
            default => null,
        };
        if (!in_array($type, ['Ticket', 'Change', 'Problem'], true)) {
            return;
        }

        $interface = Session::getCurrentInterface();
        $preferred = DisplayPreference::getForTypeUser($type, Session::getLoginUserID(), $interface);
        if (in_array(self::REFERENCE, $preferred, false)) {
            $_SESSION[self::SESSION_KEY][$interface][$type] = true;
            return;
        }

        $stored = $_SESSION['glpisearch'][$type] ?? [];
        if (!empty($_SESSION[self::SESSION_KEY][$interface][$type])) {
            self::$removedFor = $type;
        } elseif (self::usesReferenceFilter($_GET['criteria'] ?? $stored['criteria'] ?? [])) {
            // A search can show a reference used as a criterion without a display preference.
            return;
        }

        if (isset($_SESSION['glpisearch'][$type])) {
            self::replaceSort($_SESSION['glpisearch'][$type], []);
        }
        if (self::replaceSort($_GET, $stored)) {
            $_REQUEST['sort'] = $_GET['sort'];
            $_REQUEST['order'] = $_GET['order'];
            $query = $kernel->getMainRequest()->query;
            $query->set('sort', $_GET['sort']);
            $query->set('order', $_GET['order']);
        }
    }

    public static function wasRemoved(string $type): bool
    {
        return self::$removedFor === $type;
    }

    private static function usesReferenceFilter(mixed $criteria): bool
    {
        foreach (is_array($criteria) ? $criteria : [] as $rule) {
            if (is_array($rule) && (
                in_array($rule['field'] ?? null, [self::REFERENCE, (string) self::REFERENCE], true)
                || self::usesReferenceFilter($rule['criteria'] ?? [])
            )) {
                return true;
            }
        }
        return false;
    }

    private static function replaceSort(array &$state, array $defaults): bool
    {
        $fields = array_values((array) ($state['sort'] ?? []));
        $orders = array_values((array) ($state['order'] ?? $defaults['order'] ?? []));
        $sort = [];
        $order = [];
        $removed = null;
        foreach ($fields as $index => $field) {
            $direction = ($orders[$index] ?? '') === 'DESC' ? 'DESC' : 'ASC';
            if (in_array($field, [self::REFERENCE, (string) self::REFERENCE], true)) {
                $removed ??= $direction;
            } else {
                $sort[] = $field;
                $order[] = $direction;
            }
        }
        if ($removed === null) {
            return false;
        }
        $state['sort'] = $sort ?: [self::NATIVE_ID];
        $state['order'] = $order ?: [$removed];
        return true;
    }
}
