<?php

declare(strict_types=1);

require_once dirname(__DIR__) .
    '/src/TicketColumnLabel.php';

use GlpiPlugin\Customnumbering\TicketColumnLabel;

$valid = [
    ['Ticket #', 'Ticket #'],
    ['Reference', 'Reference'],
    ['Service Desk #', 'Service Desk #'],
    ['Case Number', 'Case Number'],
    ['Référence', 'Référence'],
    ['Ticket / Case', 'Ticket / Case'],
    ['Incident & Request', 'Incident & Request'],
    ['  Custom ID  ', 'Custom ID'],
    [str_repeat('A', 40), str_repeat('A', 40)],
];

$invalid = [
    '',
    '   ',
    '<script>',
    'Line' . "\n" . 'break',
    'Ticket' . "\t" . '#',
    '#Ticket',
    '⭐ Ticket',
    str_repeat('A', 41),
];

$passed = 0;

foreach ($valid as [$input, $expected]) {
    $actual = TicketColumnLabel::validate($input);

    if ($actual !== $expected) {
        throw new RuntimeException(
            'FAIL: Valid label normalization.'
        );
    }

    $passed++;
    echo "PASS: Valid label accepted.\n";
}

foreach ($invalid as $input) {
    try {
        TicketColumnLabel::validate($input);
    } catch (InvalidArgumentException $error) {
        $passed++;
        echo "PASS: Invalid label rejected.\n";
        continue;
    }

    throw new RuntimeException(
        'FAIL: Invalid label accepted.'
    );
}

echo "TicketColumnLabel: {$passed}/" .
    (count($valid) + count($invalid)) .
    " PASS.\n";
