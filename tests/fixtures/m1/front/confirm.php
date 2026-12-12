<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Security\ReAuth\PasswordReAuthStrategy;
use Glpi\Security\ReAuth\ReAuthManager;
use GlpiPlugin\Cnm1proof\OperationIntent;
use GlpiPlugin\Cnm1proof\ProofAccess;

include __DIR__ . '/../../../inc/includes.php';

Session::checkCentralAccess();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$back = ProofAccess::url('proof');
$confirm = ProofAccess::url('confirm');
$intent = &$_SESSION[OperationIntent::KEY];
$manager = ReAuthManager::getInstance();

if ($method === 'GET') {
    $operation = $_GET['operation'] ?? null;
    if ($operation === null) {
        $intent = null;
        Html::redirect($back);
    }
    if (!is_string($operation) || !isset(ProofAccess::OPERATIONS[$operation])) {
        throw new AccessDeniedHttpException();
    }
    ProofAccess::check($operation);
    $intent = null;

    Html::header('Custom Numbering M1 proof', $confirm, 'config', 'plugins');
    echo '<section class="card p-3 mx-auto my-3"><h1>' . htmlescape(ProofAccess::OPERATIONS[$operation]) . ' proof</h1>';
    if (!ProofAccess::supportsPasswordSession() || !$manager->isSelectedStrategy(PasswordReAuthStrategy::class)) {
        echo '<p role="status">Operation verification is unavailable for this sign-in method.</p>';
        echo '<a href="' . htmlescape($back) . '">Return to proof tabs</a></section>';
        Html::footer();
        return;
    }

    echo '<form method="post" action="' . htmlescape($confirm) . '">';
    echo '<input type="hidden" name="action" value="prepare">';
    echo '<input type="hidden" name="operation" value="' . htmlescape($operation) . '">';
    echo '<label for="dropdown_record_type1" class="form-label">Record type</label>';
    Dropdown::showFromArray('record_type', ProofAccess::TYPES, ['rand' => 1, 'noselect2' => true]);
    echo '<label for="cnm1proof-reason" class="form-label mt-3">Reason</label>';
    echo '<textarea class="form-control" id="cnm1proof-reason" name="reason" maxlength="240" required></textarea>';
    echo '<label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="acknowledge"'
        . ' value="1" required> <span class="form-check-label">I confirm this synthetic proof.</span></label>';
    echo '<div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="' . htmlescape($back)
        . '">Cancel</a><button type="submit" class="btn btn-primary">Review confirmation</button></div>';
    echo '</form></section>';
    Html::footer();
    return;
}

if ($method !== 'POST' || $_GET !== []) {
    throw new AccessDeniedHttpException();
}

$action = $_POST['action'] ?? null;
if ($action === 'prepare') {
    $operation = $_POST['operation'] ?? null;
    $type = $_POST['record_type'] ?? null;
    $reason = $_POST['reason'] ?? null;
    if (!is_string($operation) || !isset(ProofAccess::OPERATIONS[$operation]) || !is_string($type)
        || !is_string($reason) || trim($reason) === '' || mb_strlen($reason) > 240
        || ($_POST['acknowledge'] ?? null) !== '1'
        || array_diff(array_keys($_POST), ['action', 'operation', 'record_type', 'reason', 'acknowledge']) !== []) {
        throw new AccessDeniedHttpException();
    }
    $binding = ProofAccess::binding($operation, $type);
    if ($binding === null || !$manager->isSelectedStrategy(PasswordReAuthStrategy::class)) {
        throw new AccessDeniedHttpException();
    }

    $intent = OperationIntent::prepare($binding, trim($reason), time());

    Html::header('Review confirmation', $confirm, 'config', 'plugins');
    echo '<section class="card p-3 mx-auto my-3"><h1>Review confirmation</h1>';
    echo '<p>' . htmlescape(ProofAccess::OPERATIONS[$operation] . ' · ' . ProofAccess::TYPES[$type]) . '</p>';
    echo '<p>' . htmlescape($intent['reason']) . '</p><p>This proof changes no numbering data.</p>';
    echo '<form method="post" action="' . htmlescape($confirm) . '">';
    echo '<input type="hidden" name="action" value="continue">';
    echo '<input type="hidden" name="intent" value="' . htmlescape($intent['id']) . '">';
    echo '<div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="' . htmlescape($confirm)
        . '">Cancel</a><button type="submit" class="btn btn-primary">Verify with GLPI</button></div>';
    echo '</form></section>';
    Html::footer();
    return;
}

if ($action !== 'continue' || $intent === null
    || array_diff(array_keys($_POST), ['action', 'intent', ReAuthManager::RESTORE_REFERER_PARAM]) !== []) {
    throw new AccessDeniedHttpException();
}

$id = $_POST['intent'] ?? null;
$binding = ProofAccess::binding($intent['binding']['operation'], $intent['binding']['type']);
$now = time();
if (is_string($id) && hash_equals($intent['id'], $id)
    && ($binding !== $intent['binding'] || $intent['expires'] <= $now)) {
    $intent = null;
    throw new AccessDeniedHttpException();
}

if (OperationIntent::matches($intent, $id, $binding, 'prepared', $now)
    && $manager->isSelectedStrategy(PasswordReAuthStrategy::class)) {
    $intent['state'] = 'pending';
    try {
        $manager->redirectToReauth();
    } catch (AccessDeniedHttpException $exception) {
        $intent = null;
        throw $exception;
    }
}

if (!OperationIntent::consume($intent, $id, $binding, $now)) {
    throw new AccessDeniedHttpException();
}

Html::header('Verification complete', $confirm, 'config', 'plugins');
echo '<section class="card p-3 mx-auto my-3"><h1>Verification complete</h1>';
echo '<p role="status">Native verification matched this operation. No numbering data changed.</p>';
echo '<a href="' . htmlescape($back) . '">Return to proof tabs</a></section>';
Html::footer();
