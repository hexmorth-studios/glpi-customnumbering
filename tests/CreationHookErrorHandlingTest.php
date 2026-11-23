<?php

declare(strict_types=1);

require_once '/var/www/glpi/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    require_once dirname(__DIR__) . '/hook.php';

    $logger = new class {
        public array $entries = [];

        public function error(
            string $message,
            array $context = []
        ): void {
            $this->entries[] = [$message, $context];
        }
    };

    $originalDB = $GLOBALS['DB'] ?? null;
    $originalLogger = $GLOBALS['PHPLOGGER'] ?? null;

    try {
        // Simulate unavailable DB without modifying its
        // real connection or any persistent database record.
        $GLOBALS['DB'] = null;
        $GLOBALS['PHPLOGGER'] = $logger;

        $ticket = new Ticket();
        $ticket->fields['id'] = 987654321;
        $ticket->fields['type'] = Ticket::INCIDENT_TYPE;
        $ticket->fields['is_template'] = 0;

        plugin_customnumbering_item_add($ticket);

        if (count($logger->entries) !== 1) {
            throw new RuntimeException(
                'STOP: Expected one diagnostic log entry.'
            );
        }

        [$message, $context] = $logger->entries[0];

        if (
            $message !==
                'Custom Numbering reference allocation failed' ||
            ($context['itemtype'] ?? '') !== 'Ticket' ||
            ($context['items_id'] ?? '') !== '987654321' ||
            ($context['error_class'] ?? '') !==
                RuntimeException::class
        ) {
            throw new RuntimeException(
                'STOP: Unexpected diagnostic content.'
            );
        }

        echo "PASS: Allocation failure safely contained.\n";
        echo "PASS: Diagnostic contains record identity.\n";

        $computer = new Computer();
        $computer->fields['id'] = 12345;

        plugin_customnumbering_item_add($computer);

        if (count($logger->entries) !== 1) {
            throw new RuntimeException(
                'STOP: Unsupported record generated an error.'
            );
        }

        echo "PASS: Unsupported object ignored.\n";

    } finally {
        $GLOBALS['DB'] = $originalDB;
        $GLOBALS['PHPLOGGER'] = $originalLogger;
    }

    echo "GLPI-029-P4B error-handling test PASS.\n";

} finally {
    $kernel->shutdown();
}
