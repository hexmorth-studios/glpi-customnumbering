<?php

declare(strict_types=1);

require_once '/var/www/glpi/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    require_once dirname(__DIR__) .
        '/src/RecordTypeResolver.php';

    $resolve = \GlpiPlugin\Customnumbering\RecordTypeResolver::class;

    $ticket = static function ($type): \Ticket {
        $item = new \Ticket();

        if ($type !== null) {
            $item->fields['type'] = $type;
        }

        return $item;
    };

    $cases = [
        ['Incident', $ticket(\Ticket::INCIDENT_TYPE), 'incident'],
        ['Request', $ticket(\Ticket::DEMAND_TYPE), 'request'],
        ['String incident type', $ticket('1'), 'incident'],
        ['String request type', $ticket('2'), 'request'],
        ['Change', new \Change(), 'change'],
        ['Problem', new \Problem(), 'problem'],
        ['Missing ticket type', $ticket(null), null],
        ['Unknown ticket type', $ticket(999), null],
        ['Invalid ticket type', $ticket('invalid'), null],
        ['Unrelated GLPI object', new \Computer(), null],
    ];

    $passed = 0;

    foreach ($cases as [$name, $item, $expected]) {
        $actual = $resolve::resolve($item);

        if ($actual !== $expected) {
            throw new \RuntimeException(
                "FAIL: {$name}; expected " .
                var_export($expected, true) .
                ', received ' . var_export($actual, true)
            );
        }

        echo "PASS: {$name}\n";
        $passed++;
    }

    echo "RecordTypeResolver: {$passed}/" .
        count($cases) . " PASS.\n";
} finally {
    $kernel->shutdown();
}
