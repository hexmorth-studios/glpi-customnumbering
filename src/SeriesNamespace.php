<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use InvalidArgumentException;

final class SeriesNamespace
{
    public static function assertAvailable(
        DBmysql $db,
        array $proposal,
        array $current,
        string $action,
        bool $retire,
        array $resetProposals = [],
        array $replacedReferences = [],
        ?int $through = null
    ): void {
        $references = StorageSchema::REFERENCES;
        $column = $db->doQuery("SHOW FULL COLUMNS FROM `$references` WHERE Field = 'reference'")->fetch_assoc();
        $collation = $column['Collation'] ?? '';
        // These GLPI collations order the ASCII digits lexicographically, without numeric tailoring.
        // All members of a fixed-width formatted range are between its two endpoints.
        $charset = match ($collation) {
            'utf8mb4_unicode_ci', 'utf8mb4_bin' => 'utf8mb4',
            'utf8_unicode_ci', 'utf8mb3_unicode_ci', 'utf8_bin', 'utf8mb3_bin' => 'utf8mb3',
            default => throw new InvalidArgumentException('The database reference collation cannot be verified.'),
        };
        $literal = static function (string $value) use ($charset, $collation): string {
            if ($charset === 'utf8mb3' && preg_match('/[\x{10000}-\x{10FFFF}]/u', $value)) {
                throw new InvalidArgumentException('This reference prefix is outside the database character set.');
            }
            return "CONVERT(X'" . bin2hex($value) . "' USING $charset) COLLATE $collation";
        };
        $prefix = $literal($proposal['prefix']);
        $first = $literal(self::format($proposal, (int) $proposal['start_number']));
        $last = $literal(self::format($proposal, $through ?? self::maximum($proposal)));
        $limit = $replacedReferences === [] ? ' LIMIT 1' : '';
        foreach ($db->doQuery("SELECT id FROM `$references` WHERE reference BETWEEN $first AND $last$limit") as $issued) {
            if (!isset($replacedReferences[$issued['id']])) {
                throw new InvalidArgumentException($through === null
                    ? 'The proposed range overlaps an issued reference outside the reset scope. Choose a different range or prefix.'
                    : 'The reservation overlaps an issued reference. Review the active numbering range.');
            }
        }
        foreach ($resetProposals as $otherType => $other) {
            if ($otherType === $proposal['record_type']) {
                continue;
            }
            $otherPrefix = $literal($other['prefix']);
            if ($db->doQuery("SELECT ($prefix = $otherPrefix)")->fetch_row()[0]) {
                throw new InvalidArgumentException('Affected record types must have distinct numbering prefixes.');
            }
            self::assertDisjoint($db, $literal, $other, $other['start_number'], self::maximum($other), $first, $last);
        }

        $series = StorageSchema::SERIES;
        foreach ($db->doQuery("SELECT s.*, CONVERT(s.prefix USING $charset) COLLATE $collation = $prefix AS same_prefix"
            . " FROM `$series` s") as $row) {
            if (isset($resetProposals[$row['record_type']])
                || ($action === 'enable' && $row['record_type'] === $proposal['record_type'])) {
                continue;
            }
            $isCurrent = (string) $row['id'] === (string) $current['active_series_id'];
            $samePrefix = (bool) $row['same_prefix'];
            if ($isCurrent && !$retire && $action !== 'start_new_series') {
                continue;
            }
            $onlyConsumed = $action !== 'start_new_series'
                && $row['record_type'] === $proposal['record_type']
                && $row['prefix'] === $proposal['prefix']
                && ($isCurrent || $row['retired_at'] !== null);
            if ($samePrefix && !$onlyConsumed) {
                throw new InvalidArgumentException('This prefix belongs to an existing series. Choose a distinct prefix.');
            }
            $end = self::maximum($row);
            $start = (int) $row['start_number'];
            if ($start < 1 || $start > $end) {
                throw new InvalidArgumentException('A protected series range cannot be verified.');
            }
            if ($onlyConsumed) {
                $next = $isCurrent ? $current['next_number'] : $row['retired_next_number'];
                if (SeriesStatistics::capacity($row, ['next_number' => $next]) === null) {
                    throw new InvalidArgumentException('The previous range cannot be verified. Choose a distinct prefix.');
                }
                $end = (int) $next - 1;
            }
            self::assertDisjoint($db, $literal, $row, $start, $end, $first, $last);
        }

        $reservations = $db->request([
            'SELECT' => ['s.prefix', 's.digits', 'o.reserved_from', 'o.reserved_count'],
            'FROM' => StorageSchema::OPERATIONS . ' AS o',
            'LEFT JOIN' => [$series . ' AS s' => ['ON' => ['s' => 'id', 'o' => 'series_id']]],
            'WHERE' => ['NOT' => ['o.confirmed_at' => null]],
        ]);
        foreach ($reservations as $row) {
            $start = (int) $row['reserved_from'];
            $count = (int) $row['reserved_count'];
            if ($start < 1 || $count < 1 || $start > self::maximum($row)
                || $count - 1 > self::maximum($row) - $start) {
                throw new InvalidArgumentException('A historical reservation cannot be verified.');
            }
            self::assertDisjoint($db, $literal, $row, $start, $start + $count - 1, $first, $last);
        }
    }

    private static function maximum(array $series): int
    {
        $width = (int) $series['digits'];
        if ($width < 1 || $width > 18 || !is_string($series['prefix'])) {
            throw new InvalidArgumentException('A protected series range cannot be verified.');
        }
        return 10 ** $width - 1;
    }

    private static function format(array $series, int $number): string
    {
        return ReferenceFormatter::format($series['prefix'], $number, (int) $series['digits']);
    }

    private static function assertDisjoint(
        DBmysql $db,
        callable $literal,
        array $series,
        int $start,
        int $end,
        string $first,
        string $last
    ): void {
        // An untouched retired series has no consumed interval.
        if ($end < $start) {
            return;
        }
        $otherFirst = $literal(self::format($series, $start));
        $otherLast = $literal(self::format($series, $end));
        if ($db->doQuery("SELECT ($first <= $otherLast AND $otherFirst <= $last)")->fetch_row()[0]) {
            throw new InvalidArgumentException('The proposed range overlaps a protected series or reservation. Choose a different range or prefix.');
        }
    }
}
