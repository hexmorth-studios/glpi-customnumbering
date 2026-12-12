<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Cnm1proof\OperationIntent;
use GlpiPlugin\Cnm1proof\ProofAccess;

require __DIR__ . '/fixtures/m1/src/OperationIntent.php';
require __DIR__ . '/fixtures/m1/src/ProofAccess.php';

function expect(bool $actual, string $scenario): void
{
    if (!$actual) {
        throw new RuntimeException($scenario);
    }
    echo 'PASS: ' . $scenario . PHP_EOL;
}

$now = 1000;
$binding = [
    'actor' => 7,
    'profile' => 4,
    'session' => 'session-one',
    'operation' => 'rotation',
    'type' => 'incident',
    'revision' => 'revision-one',
];
$intent = OperationIntent::prepare($binding, 'Synthetic confirmation', $now);
$id = $intent['id'];
expect(OperationIntent::matches($intent, $id, $binding, 'prepared', $now), 'Prepared intent matches');
expect(!OperationIntent::consume($intent, $id, $binding, $now), 'Prepared state cannot complete');
$intent['state'] = 'pending';
expect(!OperationIntent::consume($intent, $id, $binding, $now), 'Pending state without native receipt cannot complete');

$intent['state'] = 'verified';
foreach ([
    'actor' => 8,
    'profile' => 5,
    'session' => 'session-two',
    'operation' => 'historical',
    'type' => 'change',
    'revision' => 'revision-two',
] as $field => $other) {
    expect(
        !OperationIntent::consume($intent, $id, array_replace($binding, [$field => $other]), $now),
        'Rejects mismatched ' . $field
    );
}
expect(!OperationIntent::consume($intent, $id, null, $now), 'Missing current authority cannot complete');
expect(!OperationIntent::consume($intent, 'other-id', $binding, $now), 'Rejects a different intent ID');
expect(!OperationIntent::consume($intent, [$id], $binding, $now), 'Rejects array-valued intent ID');
expect(
    !OperationIntent::consume($intent, $id, $binding, $now + OperationIntent::LIFETIME),
    'Rejects intent at its expiry boundary'
);
expect(
    OperationIntent::consume($intent, $id, $binding, $now + OperationIntent::LIFETIME - 1),
    'Consumes a fresh matching verified intent'
);
expect(!OperationIntent::consume($intent, $id, $binding, $now), 'Rejects completed intent replay');

define('GLPI_DISABLE_REAUTH', true);
expect(ProofAccess::binding('rotation', 'incident') === null, 'Rejects GLPI native reauthentication bypass setting');
