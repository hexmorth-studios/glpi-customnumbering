<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Cnm1proof\ProofAccess;

include __DIR__ . '/../../../inc/includes.php';

Session::checkCentralAccess();

$visibleOperations = array_filter(
    ProofAccess::OPERATIONS,
    static fn ($operation) => ProofAccess::allowed($operation),
    ARRAY_FILTER_USE_KEY
);
$pages = [
    'configuration' => ProofAccess::allowed('configuration') ? 'Configuration' : null,
    'operations' => $visibleOperations !== [] ? 'Operations' : null,
    'audit' => ProofAccess::allowed('audit') ? 'Audit Logs' : null,
];
$visiblePages = array_filter($pages);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || $visiblePages === []) {
    throw new AccessDeniedHttpException();
}

if (isset($_GET['view'])) {
    $view = $_GET['view'];
    if (!is_string($view) || !isset($visiblePages[$view])) {
        throw new AccessDeniedHttpException();
    }

    echo '<section class="card-body" aria-label="' . htmlescape($visiblePages[$view]) . '">';
    if ($view === 'configuration') {
        echo '<a href="' . htmlescape($CFG_GLPI['root_doc'] . '/plugins/customnumbering/front/config.php')
            . '">Open Custom Numbering configuration</a>';
    } elseif ($view === 'operations') {
        foreach ($visibleOperations as $operation => $label) {
            $url = ProofAccess::url('confirm') . '?operation=' . $operation;
            echo '<p><a href="' . htmlescape($url) . '">' . htmlescape($label) . ' proof</a></p>';
        }
    } else {
        echo '<p>Audit fixture contains no entries.</p>';
    }
    echo '</section>';
    return;
}

Html::header('Custom Numbering M1 proof', ProofAccess::url('proof'), 'config', 'plugins');
echo '<main class="container-xl py-3"><h1>Custom Numbering M1 proof</h1>';
$tabs = [];
foreach ($visiblePages as $view => $title) {
    $tabs[$view] = ['title' => $title, 'url' => ProofAccess::url('proof'), 'params' => 'view=' . $view . '&_glpi_tab=' . $view];
}
Ajax::createTabs('cnm1proof-tabs', 'cnm1proof-content', $tabs, 'cnm1proof', 0, 'horizontal');
echo '</main>';
Html::footer();
