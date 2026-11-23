<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/ReferenceFormatter.php';

use GlpiPlugin\Customnumbering\ReferenceFormatter;

$validCases = [
    ['I', 1, 6, 'I000001'],
    ['REQ-', 25, 8, 'REQ-00000025'],
    ['CR/', 150, 5, 'CR/00150'],
    ['INC-2026-', 42, 4, 'INC-2026-0042'],
    ['', 1, 4, '0001'],
    ['Prø-', 7, 3, 'Prø-007'],
];

foreach ($validCases as [$prefix, $sequence, $digits, $expected]) {
    $actual = ReferenceFormatter::format(
        $prefix, $sequence, $digits
    );

    if ($actual !== $expected) {
        throw new RuntimeException(
            "Expected $expected, received $actual"
        );
    }

    echo "PASS: $actual\n";
}

$invalidCases = [
    ['I', 0, 6],
    ['I', -1, 6],
    ['I', 1000000, 6],
    ['I', 1, 0],
    ['I', 1, 19],
    ["I\n", 1, 6],
    [' I', 1, 6],
    [str_repeat('X', 33), 1, 6],
];

foreach ($invalidCases as [$prefix, $sequence, $digits]) {
    $rejected = false;

    try {
        ReferenceFormatter::format(
            $prefix, $sequence, $digits
        );
    } catch (\InvalidArgumentException $e) {
        $rejected = true;
    }

    if (!$rejected) {
        throw new RuntimeException(
            'Invalid input was accepted.'
        );
    }

    echo "PASS: Invalid input rejected\n";
}

echo "All 14 formatter tests passed.\n";
