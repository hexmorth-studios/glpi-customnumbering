<?php

declare(strict_types=1);

require_once dirname(__DIR__) .
    '/src/TicketHeadingReference.php';

use GlpiPlugin\Customnumbering\TicketHeadingReference;

$tests = [
    [6, 'INC-000004', 'INC-000004'],
    [5, 'REQ-000001', 'REQ-000001'],
    [3, 'TEST-000002', 'TEST-000002'],
];

$passed = 0;

foreach ($tests as [$id, $reference, $expected]) {
    $markup = TicketHeadingReference::markupFor(
        $id,
        $reference
    );

    if (
        !str_contains($markup, 'data-cn-ticket-id="' . $id . '"') ||
        !str_contains($markup, 'data-cn-reference="' . $expected . '"')
    ) {
        throw new RuntimeException(
            'FAIL: Expected reference marker missing.'
        );
    }

    $passed++;
}

foreach ([
    [0, 'INC-000001'],
    [-1, 'INC-000001'],
    [8, null],
    [8, ''],
    [8, '   '],
] as [$id, $reference]) {
    if (
        TicketHeadingReference::markupFor(
            $id,
            $reference
        ) !== ''
    ) {
        throw new RuntimeException(
            'FAIL: Marker emitted without valid reference.'
        );
    }

    $passed++;
}

$escaped = TicketHeadingReference::markupFor(
    6,
    'REF-"><script>'
);

if (
    !str_contains($escaped, '&quot;') ||
    !str_contains($escaped, '&lt;script&gt;') ||
    str_contains($escaped, '<script>')
) {
    throw new RuntimeException(
        'FAIL: Reference value not HTML escaped.'
    );
}

$passed++;

echo "TicketHeadingReference: {$passed}/9 PASS.\n";
