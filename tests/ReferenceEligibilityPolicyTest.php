<?php

declare(strict_types=1);

require_once dirname(__DIR__) .
    '/src/ReferenceEligibilityPolicy.php';

use GlpiPlugin\Customnumbering\ReferenceEligibilityPolicy;

$validCases = [
    ['ID 1, threshold 1', 1, 1, true],
    ['Below threshold', 99, 100, false],
    ['Exactly at threshold', 100, 100, true],
    ['Above threshold', 101, 100, true],
    ['String threshold', 500, '500', true],
    ['Below string threshold', 499, '500', false],
    ['Independent IDs', 2, 100, false],
    ['Large threshold', 1000, 1000, true],
    ['Maximum supported ID', PHP_INT_MAX, PHP_INT_MAX, true],
];

$passed = 0;

foreach ($validCases as [
    $name,
    $itemId,
    $minimum,
    $expected
]) {
    $actual = ReferenceEligibilityPolicy::allows(
        $itemId,
        $minimum
    );

    if ($actual !== $expected) {
        throw new RuntimeException(
            "FAIL: {$name}."
        );
    }

    echo "PASS: {$name}\n";
    $passed++;
}

$invalidCases = [
    ['Zero record ID', 0, 1],
    ['Negative record ID', -1, 1],
    ['Zero threshold', 1, 0],
    ['Negative threshold', 1, -1],
    ['Empty threshold', 1, ''],
    ['Non-integer threshold', 1, '1.5'],
    ['Leading-zero threshold', 1, '01'],
    ['Out-of-range threshold', 1, (string) PHP_INT_MAX . '0'],
];

foreach ($invalidCases as [
    $name,
    $itemId,
    $minimum
]) {
    try {
        ReferenceEligibilityPolicy::allows(
            $itemId,
            $minimum
        );
    } catch (InvalidArgumentException $error) {
        echo "PASS: {$name} rejected\n";
        $passed++;
        continue;
    }

    throw new RuntimeException(
        "FAIL: {$name} was accepted."
    );
}

echo "ReferenceEligibilityPolicy: {$passed}/" .
    (count($validCases) + count($invalidCases)) .
    " PASS.\n";
