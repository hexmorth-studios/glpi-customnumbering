<?php

declare(strict_types=1);

require_once '/var/www/glpi/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    require_once dirname(__DIR__) .
        '/src/ReferenceTab.php';

    global $DB;

    if (!$DB instanceof DBmysql || !$DB->connected) {
        throw new RuntimeException(
            'STOP: GLPI database unavailable.'
        );
    }

    $class =
        \GlpiPlugin\Customnumbering\ReferenceTab::class;

    $ticket = new Ticket();
    $ticket->fields['id'] = 2;
    $ticket->fields['type'] = Ticket::INCIDENT_TYPE;

    $tab = new $class();

    if ($tab->getTabNameForItem($ticket)
        !== 'Custom reference') {
        throw new RuntimeException(
            'STOP: Ticket tab title incorrect.'
        );
    }

    echo "PASS: Ticket tab title.\n";

    $reference = $class::findReference($DB, 2);

    if ($reference !== 'INC-000001') {
        throw new RuntimeException(
            'STOP: Ticket #2 reference mismatch.'
        );
    }

    echo "PASS: Ticket #2 reference is INC-000001.\n";

    if ($class::findReference($DB, 1) !== null) {
        throw new RuntimeException(
            'STOP: Historical ticket unexpectedly numbered.'
        );
    }

    echo "PASS: Existing unnumbered Ticket #1 preserved.\n";

    if (
        $class::findReference($DB, 0) !== null ||
        $tab->getTabNameForItem(new Computer()) !== ''
    ) {
        throw new RuntimeException(
            'STOP: Invalid tab target accepted.'
        );
    }

    echo "PASS: Unsupported targets rejected.\n";
    echo "GLPI-029-P6A read-only test PASS.\n";

} finally {
    $kernel->shutdown();
}
