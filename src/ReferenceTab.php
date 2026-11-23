<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use CommonDBTM;
use CommonGLPI;
use DBmysql;
use Ticket;

/**
 * Read-only native GLPI tab for custom references.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class ReferenceTab extends CommonDBTM
{
    public function getTabNameForItem(
        CommonGLPI $item,
        $withtemplate = 0
    ) {
        if (
            !$item instanceof Ticket ||
            (int) $item->getID() < 1
        ) {
            return '';
        }

        return 'Custom reference';
    }

    public static function findReference(
        DBmysql $db,
        int $ticketId
    ): ?string {
        if ($ticketId < 1) {
            return null;
        }

        $row = $db->request([
            'FROM' =>
                'glpi_plugin_customnumbering_references',
            'WHERE' => [
                'itemtype' => 'Ticket',
                'items_id' => $ticketId,
            ],
            'LIMIT' => 1,
        ])->current();

        return is_array($row)
            ? (string) $row['reference']
            : null;
    }

    public static function displayTabContentForItem(
        CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0
    ) {
        global $DB;

        if (
            !$item instanceof Ticket ||
            (int) $item->getID() < 1 ||
            !$item->canViewItem()
        ) {
            return false;
        }

        $escape = static fn ($value): string =>
            htmlspecialchars(
                (string) $value,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            );

        try {
            if (!$DB instanceof DBmysql || !$DB->connected) {
                throw new \RuntimeException(
                    'Database unavailable.'
                );
            }

            $reference = self::findReference(
                $DB,
                (int) $item->getID()
            );

            echo '<div class="container-fluid py-3">';
            echo '<div class="card">';
            echo '<div class="card-body">';
            echo '<h3 class="h4 mb-3">Custom reference</h3>';

            if ($reference === null) {
                echo '<div class="alert alert-info mb-0">';
                echo 'No custom reference has been assigned ';
                echo 'to this ticket.';
                echo '</div>';
            } else {
                echo '<div class="text-muted mb-1">';
                echo 'Assigned reference';
                echo '</div>';
                echo '<div class="fs-2 fw-semibold ';
                echo 'font-monospace text-break">';
                echo $escape($reference);
                echo '</div>';
                echo '<p class="text-muted mt-3 mb-0">';
                echo 'GLPI internal ticket ID: ';
                echo $escape($item->getID());
                echo '. This ID is not changed by the plugin.';
                echo '</p>';
            }

            echo '</div></div></div>';

        } catch (\Throwable $error) {
            error_log(
                'Custom Numbering display error: ' .
                get_class($error)
            );

            echo '<div class="alert alert-warning">';
            echo 'Custom reference temporarily unavailable.';
            echo '</div>';
        }

        return true;
    }
}
