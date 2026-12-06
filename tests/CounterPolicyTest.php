<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/CounterPolicy.php';
require_once __DIR__ . '/../src/ReferenceFormatter.php';

use GlpiPlugin\Customnumbering\CounterPolicy;
use GlpiPlugin\Customnumbering\ReferenceFormatter;

$singleDigitConfig = ['start_number' => '9', 'digits' => '1'];
$maxWidthConfig = ['start_number' => 999999999999999999, 'digits' => 18];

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

$exhausted = [
    [$singleDigitConfig, 9, 1, 10, 10],
    [
        $maxWidthConfig, 999999999999999999, 18,
        '1000000000000000000', 1000000000000000000,
    ],
];

foreach ($exhausted as [$config, $start, $width, $storedNext, $expected]) {
    $next = CounterPolicy::resolveNext(
        $config, ['next_number' => $storedNext], true, $start, $width
    );

    if ($next !== $expected) {
        throw new RuntimeException("Exhausted counter changed at width $width.");
    }

    try {
        ReferenceFormatter::format('INC-', $next, $width);
    } catch (\InvalidArgumentException $error) {
        echo "PASS: Exhausted counter at width $width is preserved and cannot be formatted\n";
        continue;
    }

    throw new RuntimeException("Exhausted counter formatted at width $width.");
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
    [$singleDigitConfig, ['next_number' => 10], false, 9, 1],
    [$singleDigitConfig, ['next_number' => 10], true, 8, 1],
    [$singleDigitConfig, ['next_number' => 11], true, 9, 1],
    [$singleDigitConfig, ['next_number' => '010'], true, 9, 1],
    [$singleDigitConfig, ['next_number' => 10.0], true, 9, 1],
    [['start_number' => 9, 'digits' => 2], ['next_number' => 10], true, 9, 1],
    [['start_number' => 10, 'digits' => 1], ['next_number' => 10], true, 10, 1],
    [
        $maxWidthConfig, ['next_number' => '1000000000000000001'],
        true, 999999999999999999, 18,
    ],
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

echo 'CounterPolicy: ' . (count($valid) + count($exhausted) + count($invalid)) .
    " cases passed.\n";
