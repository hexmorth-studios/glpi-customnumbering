<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/ReferenceFormatter.php';
require_once __DIR__ . '/../src/ConfigurationValidator.php';

use GlpiPlugin\Customnumbering\ConfigurationValidator;
use GlpiPlugin\Customnumbering\ReferenceFormatter;

$validCases = [
    ['incident', 'I', '6', '1', true, 'I000001'],
    ['request', 'REQ/', '5', '42', true, 'REQ/00042'],
    ['change', 'CR-', '8', '99', false, 'CR-00000099'],
    ['problem', 'Prø-', '3', '7', true, 'Prø-007'],
    ['incident', '', '4', '1', true, '0001'],
    ['request', 'INC-2026-', '4', '42', true, 'INC-2026-0042'],
];

foreach ($validCases as [$type, $prefix, $digits, $start, $enabled, $expected]) {
    $config = ConfigurationValidator::validate(
        $type, $prefix, $digits, $start, $enabled
    );

    $actual = ReferenceFormatter::format(
        $config['prefix'],
        $config['start_number'],
        $config['digits']
    );

    if ($actual !== $expected ||
        $config['is_enabled'] !== (int) $enabled) {
        throw new RuntimeException('Validation mismatch.');
    }

    echo "PASS: Valid configuration $type -> $actual\n";
}

$invalidCases = [
    ['unknown', 'I', '6', '1', true],
    ['incident', ' I', '6', '1', true],
    ['incident', 'I', '0', '1', true],
    ['incident', 'I', '19', '1', true],
    ['incident', 'I', '6', '0', true],
    ['incident', 'I', '6', '0001', true],
    ['incident', 'I', '2', '100', true],
    ['incident', "I\n", '6', '1', true],
    ['incident', str_repeat('A', 33), '6', '1', true],
    ['incident', 'I', '6', '9999999999999999999', true],
    ['incident', 'I', '1.0', '1', true],
    ['incident', 'I', '6', '1e2', true],
];

foreach ($invalidCases as $case) {
    try {
        ConfigurationValidator::validate(...$case);
    } catch (\InvalidArgumentException) {
        echo "PASS: Invalid configuration rejected\n";
        continue;
    }

    throw new RuntimeException(
        'Invalid configuration was accepted.'
    );
}

echo "All 18 configuration validation tests passed.\n";
