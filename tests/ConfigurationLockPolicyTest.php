<?php

declare(strict_types=1);

require_once dirname(__DIR__) .
    '/src/ConfigurationLockPolicy.php';

use GlpiPlugin\Customnumbering\ConfigurationLockPolicy;

$base = [
    'record_type' => 'incident',
    'prefix' => 'INC-',
    'digits' => 6,
    'start_number' => 1,
    'min_glpi_id' => 1,
    'is_enabled' => 1,
];

$edit = static fn(array $changes): array =>
    array_replace($base, $changes);

$legacy = $base;
unset($legacy['min_glpi_id']);

$missingThreshold = $base;
unset($missingThreshold['min_glpi_id']);

$cases = [
    [
        'First configuration permitted',
        null, $base, false, 'ok',
    ],
    [
        'All setup fields editable before first reference',
        $base,
        $edit([
            'prefix' => 'TKT-',
            'digits' => 8,
            'start_number' => 500,
            'min_glpi_id' => 100,
        ]),
        false, 'ok',
    ],
    [
        'Unchanged settings after first reference',
        $base, $base, true, 'ok',
    ],
    [
        'Disable numbering after first reference',
        $base, $edit(['is_enabled' => 0]),
        true, 'ok',
    ],
    [
        'Re-enable numbering after first reference',
        $edit(['is_enabled' => 0]),
        $base, true, 'ok',
    ],
    [
        'Reject prefix change',
        $base, $edit(['prefix' => 'NEW-']),
        true, 'invalid',
    ],
    [
        'Reject number width change',
        $base, $edit(['digits' => 8]),
        true, 'invalid',
    ],
    [
        'Reject initial sequence change',
        $base, $edit(['start_number' => 100]),
        true, 'invalid',
    ],
    [
        'Reject GLPI ID threshold change',
        $base, $edit(['min_glpi_id' => 100]),
        true, 'invalid',
    ],
    [
        'Legacy threshold defaults to one',
        $legacy, $base, true, 'ok',
    ],
    [
        'Legacy threshold cannot change after assignment',
        $legacy, $edit(['min_glpi_id' => 100]),
        true, 'invalid',
    ],
    [
        'Reject missing candidate threshold',
        $base, $missingThreshold, true, 'invalid',
    ],
    [
        'Reject numbered type without configuration',
        null, $base, true, 'runtime',
    ],
];

$passed = 0;

foreach ($cases as [
    $name,
    $existing,
    $candidate,
    $hasReferences,
    $expected,
]) {
    $actual = 'ok';

    try {
        ConfigurationLockPolicy::assertAllowed(
            $existing,
            $candidate,
            $hasReferences
        );
    } catch (InvalidArgumentException $error) {
        $actual = 'invalid';
    } catch (RuntimeException $error) {
        $actual = 'runtime';
    }

    if ($actual !== $expected) {
        throw new RuntimeException(
            "FAIL: {$name}; expected {$expected}, got {$actual}."
        );
    }

    echo "PASS: {$name}\n";
    $passed++;
}

echo "ConfigurationLockPolicy: {$passed}/" .
    count($cases) . " PASS.\n";
