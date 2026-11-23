<?php

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use CommonDBTM;
use DBmysql;

/**
 * Connect eligible GLPI records to the reference allocator.
 *
 * Automatic hook registration is intentionally inactive.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
final class CreationHookHandler
{
    public static function targetFor(CommonDBTM $item): ?array
    {
        $itemType = get_class($item);

        if (!in_array(
            $itemType,
            ['Ticket', 'Change', 'Problem'],
            true
        )) {
            return null;
        }

        $recordType = RecordTypeResolver::resolve($item);

        if ($recordType === null) {
            return null;
        }

        if ((int) ($item->fields['is_template'] ?? 0) !== 0) {
            return null;
        }

        $rawId = $item->getID();

        if (!is_int($rawId) && !is_string($rawId)) {
            return null;
        }

        if (
            preg_match('/\A[1-9][0-9]*\z/D', (string) $rawId)
            !== 1
        ) {
            return null;
        }

        $id = filter_var(
            (string) $rawId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($id === false) {
            return null;
        }

        return [$recordType, $itemType, $id];
    }

    public static function handle(
        CommonDBTM $item,
        DBmysql $db
    ): ?string {
        $target = self::targetFor($item);

        if ($target === null) {
            return null;
        }

        return ReferenceAllocator::allocate(
            $db,
            $target[0],
            $target[1],
            $target[2]
        );
    }
}
