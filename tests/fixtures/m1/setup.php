<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

function plugin_version_cnm1proof(): array
{
    return [
        'name' => 'Custom Numbering M1 fixture',
        'version' => '1.0.0',
        'author' => 'Hexmorth Studios',
        'license' => 'GPL-3.0-or-later',
        'requirements' => ['glpi' => ['min' => '12.0.2', 'max' => '12.0.3']],
    ];
}

function plugin_init_cnm1proof(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['cnm1proof'] = true;
    $PLUGIN_HOOKS['config_page']['cnm1proof'] = 'front/proof.php';
    \Glpi\Security\ReAuth\ReAuthManager::getInstance()->registerStrategy(
        new \GlpiPlugin\Cnm1proof\BoundPassword()
    );
}
