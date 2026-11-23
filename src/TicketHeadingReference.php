<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use Ticket;
use Throwable;

/**
 * Supplies a Ticket's existing reference to the display layer.
 *
 * No numbering, creation, update or database writes.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class TicketHeadingReference
{
    public static function findReference(
        DBmysql $db,
        int $itemId,
        string $itemType = 'Ticket'
    ): ?string {
        if (
            $itemId < 1 ||
            !in_array(
                $itemType,
                ['Ticket', 'Change', 'Problem'],
                true
            )
        ) {
            return null;
        }

        $row = $db->request([
            'FROM' =>
                'glpi_plugin_customnumbering_references',
            'WHERE' => [
                'itemtype' => $itemType,
                'items_id' => $itemId,
            ],
            'LIMIT' => 1,
        ])->current();

        return is_array($row)
            && isset($row['reference'])
            ? (string) $row['reference']
            : null;
    }

    public static function markupFor(
        int $itemId,
        ?string $reference,
        string $itemType = 'Ticket'
    ): string {
        if (
            $itemId < 1 ||
            !in_array(
                $itemType,
                ['Ticket', 'Change', 'Problem'],
                true
            ) ||
            $reference === null ||
            trim($reference) === ''
        ) {
            return '';
        }

        $escaped = htmlspecialchars(
            $reference,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        return '<span hidden ' .
            'class="cn-ticket-heading-data" ' .
            'data-cn-ticket-id="' . $itemId . '" ' .
            'data-cn-itemtype="' . $itemType . '" ' .
            'data-cn-reference="' . $escaped . '">' .
            '</span>';
    }

    /**
     * Native PRE_ITIL_INFO_SECTION display hook.
     */
    public static function renderMarker(array $params): void
    {
        global $DB;

        $item = $params['item'] ?? null;

        if (
            !(
                $item instanceof Ticket ||
                $item instanceof \Change ||
                $item instanceof \Problem
            ) ||
            (int) $item->getID() < 1 ||
            !$item->canViewItem() ||
            !$DB instanceof DBmysql ||
            !$DB->connected
        ) {
            return;
        }

        try {
            $itemId = (int) $item->getID();
            $itemType = get_class($item);

            $reference = self::findReference(
                $DB,
                $itemId,
                $itemType
            );

            echo self::markupFor(
                $itemId,
                $reference,
                $itemType
            );

        } catch (Throwable $error) {
            error_log(
                'Custom Numbering heading lookup failed: ' .
                get_class($error)
            );
        }
    }
}
