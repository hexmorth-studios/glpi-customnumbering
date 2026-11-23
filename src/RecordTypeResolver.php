<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use Change;
use CommonDBTM;
use Problem;
use Ticket;

/**
 * Map native GLPI records to plugin numbering types.
 *
 * Unsupported records and unsupported ticket types return null.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class RecordTypeResolver
{
    public static function resolve(CommonDBTM $item): ?string
    {
        if ($item instanceof Ticket) {
            $type = $item->fields['type'] ?? null;

            // Only accept native GLPI incident/request types.
            if (!is_int($type) && !is_string($type)) {
                return null;
            }

            if (
                !preg_match('/\A[0-9]+\z/D', (string) $type)
            ) {
                return null;
            }

            return match ((int) $type) {
                Ticket::INCIDENT_TYPE => 'incident',
                Ticket::DEMAND_TYPE => 'request',
                default => null,
            };
        }

        if ($item instanceof Change) {
            return 'change';
        }

        if ($item instanceof Problem) {
            return 'problem';
        }

        return null;
    }
}
