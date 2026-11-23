<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/CounterPolicy.php';

use GlpiPlugin\Customnumbering\CounterPolicy;

$valid = [
    [null, null, false, 1, 6, 1],
    [null, null, false, 125, 6, 125],
    [['start_number'=>1], ['next_number'=>1], false, 1, 6, 1],
    [['start_number'=>1], ['next_number'=>1], false, 100, 6, 100],
    [['start_number'=>1], ['next_number'=>15], true, 1, 6, 15],
    [['start_number'=>1], ['next_number'=>15], false, 1, 6, 15],
    [['start_number'=>'10'], ['next_number'=>'12'], true, 10, 8, 12],
];

foreach ($valid as $case) {
    $expected = array_pop($case);
    $actual = CounterPolicy::resolveNext(...$case);

    if ($actual !== $expected) {
        throw new RuntimeException('Counter mismatch.');
    }

    echo "PASS: Counter preserved/resolved as $actual\n";
}

$invalid = [
    [null, null, false, 0, 6],
    [null, null, false, 1, 0],
    [null, null, false, 1, 19],
    [null, null, true, 1, 6],
    [['start_number'=>1], null, false, 1, 6],
    [null, ['next_number'=>1], false, 1, 6],
    [['start_number'=>1], ['next_number'=>10], true, 100, 6],
    [['start_number'=>1], ['next_number'=>10], false, 100, 6],
    [['start_number'=>1], ['next_number'=>1000], true, 1, 3],
    [['start_number'=>1], ['next_number'=>0], false, 1, 6],
    [['start_number'=>0], ['next_number'=>1], false, 1, 6],
];

foreach ($invalid as $case) {
    $rejected = false;

    try {
        CounterPolicy::resolveNext(...$case);
    } catch (\InvalidArgumentException | \RuntimeException) {
        $rejected = true;
    }

    if (!$rejected) {
        throw new RuntimeException(
            'Unsafe counter transition accepted.'
        );
    }

    echo "PASS: Unsafe counter transition rejected\n";
}

echo "All 18 counter policy tests passed.\n";
