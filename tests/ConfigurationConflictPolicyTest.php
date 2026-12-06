<?php

declare(strict_types=1);

require_once dirname(__DIR__) .
    '/src/ConfigurationConflictPolicy.php';

use GlpiPlugin\Customnumbering\ConfigurationConflictPolicy;

$config = static fn (
    string $type,
    string $prefix,
    bool $enabled = true
): array => [
    'record_type' => $type,
    'prefix' => $prefix,
    'is_enabled' => $enabled ? 1 : 0,
];

$cases = [
    [
        'No existing configurations',
        $config('incident', 'INC-'),
        [],
        false,
    ],
    [
        'Distinct prefixes',
        $config('incident', 'INC-'),
        [$config('request', 'REQ-')],
        false,
    ],
    [
        'Disabled candidate',
        $config('incident', 'INC-', false),
        [$config('request', 'INC-')],
        false,
    ],
    [
        'Disabled existing configuration',
        $config('incident', 'INC-'),
        [$config('request', 'INC-', false)],
        false,
    ],
    [
        'Same record type',
        $config('incident', 'INC-'),
        [$config('incident', 'INC-')],
        false,
    ],
    [
        'Shared opening letters without overlap',
        $config('incident', 'INC-'),
        [$config('request', 'INB-')],
        false,
    ],
    [
        'Several distinct types',
        $config('incident', 'INC-'),
        [
            $config('request', 'REQ-'),
            $config('change', 'CHG-'),
            $config('problem', 'PRB-'),
        ],
        false,
    ],
    [
        'Exact prefix conflict',
        $config('incident', 'INC-'),
        [$config('request', 'INC-')],
        true,
    ],
    [
        'Candidate shorter prefix',
        $config('incident', 'INC-'),
        [$config('request', 'INC-0')],
        true,
    ],
    [
        'Candidate longer prefix',
        $config('incident', 'INC-0'),
        [$config('request', 'INC-')],
        true,
    ],
    [
        'Empty candidate prefix',
        $config('incident', ''),
        [$config('request', 'REQ-')],
        true,
    ],
    [
        'Empty existing prefix',
        $config('incident', 'INC-'),
        [$config('request', '')],
        true,
    ],
    [
        'ASCII case-insensitive conflict',
        $config('incident', 'inc-'),
        [$config('request', 'INC-')],
        true,
    ],
    [
        'Unicode case-insensitive conflict',
        $config('incident', 'Ä-'),
        [$config('request', 'ä-')],
        true,
    ],
    [
        'Overlapping padded-number prefix',
        $config('incident', 'INC-0'),
        [$config('request', 'INC-')],
        true,
    ],
];

$passed = 0;

foreach ($cases as [$name, $candidate, $existing, $reject]) {
    $didReject = false;

    try {
        ConfigurationConflictPolicy::assertCompatible(
            $candidate,
            $existing
        );
    } catch (InvalidArgumentException $e) {
        if (!str_starts_with(
            $e->getMessage(),
            'Numbering prefix conflicts with enabled '
        )) {
            throw $e;
        }

        $didReject = true;
    }

    if ($didReject !== $reject) {
        throw new RuntimeException(
            "FAIL: {$name} — unexpected conflict result."
        );
    }

    echo "PASS: {$name}\n";
    $passed++;
}

echo "ConfigurationConflictPolicy: {$passed}/" .
    count($cases) . " PASS.\n";

// DWI-04I: deliberate synthetic failure; diagnostic branch only. DO NOT MERGE.
fwrite(STDERR, "DWI-04I: INTENTIONAL CI FAILURE (exit 42)\n");
exit(42);
