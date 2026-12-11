<?php

/**
 * Custom Numbering — GLPI plugin.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

define('PLUGIN_CUSTOMNUMBERING_VERSION', '0.9.0-alpha.2');

function plugin_init_customnumbering(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['customnumbering'] = true;

    \Glpi\Security\ReAuth\ReAuthManager::getInstance()->registerStrategy(
        new \GlpiPlugin\Customnumbering\SeriesPassword()
    );

    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::POST_INIT]['customnumbering'] = [
        \GlpiPlugin\Customnumbering\ReferenceListState::class, 'restoreNativeSort',
    ];

    // References are displayed through the native Ticket search
    // option registered by hook.php.

    // Display-only replacement of the Ticket navigation ID.
    // Disabled plugins do not register either hook.
    require_once __DIR__ . '/src/TicketHeadingReference.php';

    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::PRE_ITIL_INFO_SECTION]
        ['customnumbering'] = [
            \GlpiPlugin\Customnumbering\TicketHeadingReference::class,
            'renderMarker',
        ];

    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::ADD_JAVASCRIPT]
        ['customnumbering'][] =
            'js/ticket-heading-reference.js';

    // Display custom references in native ITIL search lists.
    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::ADD_JAVASCRIPT]
        ['customnumbering'][] =
            'js/search-list-reference.js';

    // Generate immutable references on creation.
    // Incidents and Requests share GLPI's Ticket class.
    // Changes and Problems use independent GLPI classes.
    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::ITEM_ADD]
        ['customnumbering'] = [
            Ticket::class => 'plugin_customnumbering_item_add',
            Change::class => 'plugin_customnumbering_item_add',
            Problem::class => 'plugin_customnumbering_item_add',
        ];

    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::ADD_CSS]['customnumbering'][] = 'css/admin.css';
    $profileTab = \GlpiPlugin\Customnumbering\ProfileAccessTab::class;
    Plugin::registerClass($profileTab, ['addtabon' => Profile::class]);
    $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::MENU_TOADD]['customnumbering']['tools'] = $profileTab;

    if (Session::haveRight(Config::$rightname, UPDATE)) {
        $PLUGIN_HOOKS['config_page']['customnumbering'] = 'front/config.php';
    }
}

function plugin_version_customnumbering(): array
{
    return [
        'name'         => 'Custom Numbering',
        'version'      => PLUGIN_CUSTOMNUMBERING_VERSION,
        'author'       => 'Hexmorth Studios',
        'license'      => 'GPL-3.0-or-later',
        'homepage'     => 'https://github.com/hexmorth-studios/glpi-customnumbering',
        'requirements' => [
            'glpi' => [
                'min' => '12.0.3',
                // GLPI checks the upper bound exclusively.
                'max' => '12.0.4',
            ],
        ],
    ];
}

function plugin_customnumbering_check_prerequisites(): bool
{
    return true;
}

function plugin_customnumbering_check_config(
    bool $verbose = false
): bool {
    global $DB;
    require_once __DIR__ . '/src/StorageSchema.php';

    return $DB instanceof DBmysql && \GlpiPlugin\Customnumbering\StorageSchema::isReady($DB);
}
