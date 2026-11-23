<?php

declare(strict_types=1);

require_once '/var/www/glpi/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

try {
    $base = dirname(__DIR__);

    require_once $base . '/src/RecordTypeResolver.php';
    require_once $base . '/src/CreationHookHandler.php';
    require_once $base . '/hook.php';

    $handler =
        \GlpiPlugin\Customnumbering\CreationHookHandler::class;

    $ticket = static function (
        $type,
        int $id,
        bool $template = false
    ): Ticket {
        $item = new Ticket();
        $item->fields['type'] = $type;
        $item->fields['id'] = $id;
        $item->fields['is_template'] = $template ? 1 : 0;
        return $item;
    };

    $change = new Change();
    $change->fields['id'] = 303;

    $problem = new Problem();
    $problem->fields['id'] = 404;

    $computer = new Computer();
    $computer->fields['id'] = 505;

    $cases = [
        ['Incident', $ticket(1, 101),
            ['incident', 'Ticket', 101]],
        ['Request', $ticket(2, 202),
            ['request', 'Ticket', 202]],
        ['Change', $change,
            ['change', 'Change', 303]],
        ['Problem', $problem,
            ['problem', 'Problem', 404]],
        ['Missing ID', $ticket(1, 0), null],
        ['Unsupported ticket type', $ticket(9, 111), null],
        ['Template', $ticket(1, 112, true), null],
        ['Unrelated Computer', $computer, null],
    ];

    $passed = 0;

    foreach ($cases as [$name, $item, $expected]) {
        $actual = $handler::targetFor($item);

        if ($actual !== $expected) {
            throw new RuntimeException(
                "STOP: $name; got " .
                var_export($actual, true)
            );
        }

        echo "PASS: $name\n";
        $passed++;
    }

    if (!function_exists('plugin_customnumbering_item_add')) {
        throw new RuntimeException(
            'STOP: Callback function unavailable.'
        );
    }

    echo "PASS: Callback function available.\n";

    require_once $base . '/setup.php';

    $hadDb = array_key_exists('DB', $GLOBALS);
    $previousDb = $GLOBALS['DB'] ?? null;

    $hadHooks = array_key_exists('PLUGIN_HOOKS', $GLOBALS);
    $previousHooks = $GLOBALS['PLUGIN_HOOKS'] ?? null;

    try {
        // Isolated test double: no database connection.
        $GLOBALS['DB'] = new class {
            public function isReplica(): bool
            {
                return false;
            }
        };

        $GLOBALS['PLUGIN_HOOKS'] = [];

        plugin_init_customnumbering();

        $expected = [
            Ticket::class => 'plugin_customnumbering_item_add',
            Change::class => 'plugin_customnumbering_item_add',
            Problem::class => 'plugin_customnumbering_item_add',
        ];

        $actual = $GLOBALS['PLUGIN_HOOKS']
            [\Glpi\Plugin\Hooks::ITEM_ADD]
            ['customnumbering'] ?? null;

        if ($actual !== $expected) {
            throw new RuntimeException(
                'STOP: Creation hook registration mismatch.'
            );
        }

        echo "PASS: Creation hooks registered correctly.\n";

    } finally {
        if ($hadDb) {
            $GLOBALS['DB'] = $previousDb;
        } else {
            unset($GLOBALS['DB']);
        }

        if ($hadHooks) {
            $GLOBALS['PLUGIN_HOOKS'] = $previousHooks;
        } else {
            unset($GLOBALS['PLUGIN_HOOKS']);
        }
    }

    echo "CreationHookHandler: {$passed}/" .
        count($cases) . " target tests PASS.\n";

} finally {
    $kernel->shutdown();
}
