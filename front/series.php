<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Security\ReAuth\PasswordReAuthStrategy;
use Glpi\Security\ReAuth\ReAuthManager;
use GlpiPlugin\Customnumbering\AdminAccess;
use GlpiPlugin\Customnumbering\AdminPage;
use GlpiPlugin\Customnumbering\AuditLog;
use GlpiPlugin\Customnumbering\BulkReset;
use GlpiPlugin\Customnumbering\HistoricalNumbering;
use GlpiPlugin\Customnumbering\HistoricalPage;
use GlpiPlugin\Customnumbering\HistoricalWorker;
use GlpiPlugin\Customnumbering\OperationJournal;
use GlpiPlugin\Customnumbering\SeriesIntent;
use GlpiPlugin\Customnumbering\SeriesOperation;

include __DIR__ . '/../../../inc/includes.php';
global $DB;

Session::checkCentralAccess();
$actor = (int) Session::getLoginUserID();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$intent = $_SESSION[SeriesIntent::KEY] ?? null;
$step = $_POST['action'] ?? null;
$historical = match (true) {
    $step === 'job_control' => true,
    in_array($step, ['confirm', 'cancel'], true) || ($method === 'GET' && $_GET === []) =>
        ($intent['binding']['action'] ?? null) === HistoricalNumbering::KIND,
    default => ($_POST['operation'] ?? $_GET['operation'] ?? null) === HistoricalNumbering::KIND,
};
$allowed = $historical ? AdminAccess::canRunHistorical($DB) : AdminAccess::canManageSeries($DB);
if (!$allowed || !in_array($method, ['GET', 'POST'], true)) {
    unset($_SESSION[SeriesIntent::KEY]);
    AuditLog::rejection($DB, $actor, null, 'access_denied', 'series_permission');
    throw new AccessDeniedHttpException();
}

if ($method === 'POST' && $step === 'job_control') {
    $id = $_POST['job'] ?? null;
    $type = $_POST['record_type'] ?? null;
    $command = $_POST['command'] ?? null;
    if ($_GET !== [] || !is_string($id) || !OperationJournal::validId($id)
        || !is_string($type) || !isset(AdminPage::TYPES[$type]) || !is_string($command)
        || ($command === 'cancel' && ($_POST['acknowledge'] ?? null) !== '1')) {
        throw new AccessDeniedHttpException();
    }
    try {
        HistoricalWorker::control($DB, $id, $type, $command);
        Session::addMessageAfterRedirect('Historical operation updated.');
    } catch (AccessDeniedHttpException $exception) {
        throw $exception;
    } catch (InvalidArgumentException $exception) {
        Session::addMessageAfterRedirect($exception->getMessage(), false, ERROR);
    } catch (Throwable) {
        Session::addMessageAfterRedirect('Could not update the historical operation. Review its current status.', false, ERROR);
    }
    Html::redirect(AdminAccess::url(['tab' => 'operations', 'type' => $type]));
    return;
}

$manager = ReAuthManager::getInstance();
if ($method === 'POST' && $step === 'confirm') {
    $type = $intent['binding']['type'] ?? null;
    $action = $intent['binding']['action'] ?? null;
    $id = $_POST['intent'] ?? null;
    if ($_GET !== [] || $intent === null || ($_POST['acknowledge'] ?? null) !== '1'
        || array_diff(array_keys($_POST), ['action', 'intent', 'acknowledge', ReAuthManager::RESTORE_REFERER_PARAM]) !== []) {
        AuditLog::rejection($DB, $actor, $type, 'access_denied', 'series_intent');
        throw new AccessDeniedHttpException();
    }

    if (SeriesIntent::matches($intent, $id, 'prepared')
        && $manager->isSelectedStrategy(PasswordReAuthStrategy::class)) {
        $_SESSION[SeriesIntent::KEY]['state'] = 'pending';
        try {
            $manager->redirectToReauth();
        } catch (AccessDeniedHttpException $exception) {
            unset($_SESSION[SeriesIntent::KEY]);
            throw $exception;
        }
    }
    if (!SeriesIntent::matches($intent, $id, 'verified')) {
        AuditLog::rejection($DB, $actor, $type, 'access_denied', 'series_intent');
        throw new AccessDeniedHttpException('This confirmation is no longer valid. Review the operation again.');
    }

    // Consume under GLPI's PHP session lock, before invoking the writer.
    unset($_SESSION[SeriesIntent::KEY]);
    try {
        if ($historical) {
            HistoricalNumbering::reserve($DB, $intent);
        } elseif ($action === 'reset_numbering') {
            BulkReset::execute($DB, $intent);
        } else {
            SeriesOperation::execute($DB, $intent);
        }
    } catch (AccessDeniedHttpException $exception) {
        AuditLog::rejection($DB, $actor, $type, 'access_denied', 'series_permission');
        throw $exception;
    } catch (InvalidArgumentException $exception) {
        AuditLog::rejection($DB, $actor, $type, $action, 'series_changed_or_unavailable');
        Session::addMessageAfterRedirect($exception->getMessage(), false, ERROR);
        Html::redirect(AdminAccess::seriesUrl(['operation' => $action, 'type' => $type]));
        return;
    } catch (Throwable) {
        AuditLog::rejection($DB, $actor, $type, $action, 'series_write_failed', failed: true);
        Session::addMessageAfterRedirect('Unable to apply the numbering change. Review the operation and retry.', false, ERROR);
        Html::redirect(AdminAccess::seriesUrl(['operation' => $action, 'type' => $type]));
        return;
    }

    Session::addMessageAfterRedirect($historical ? 'Historical range reserved. The GLPI automatic action will process it.'
        : SeriesOperation::ACTIONS[$action] . ' completed.');
    Html::redirect(AdminAccess::url(['type' => $type] + ($historical ? ['tab' => 'operations'] : [])));
    return;
}

unset($_SESSION[SeriesIntent::KEY]);
if (($method === 'GET' && $_GET === []) || ($method === 'POST' && $step === 'cancel' && $_GET === [])) {
    Html::redirect(AdminAccess::url(['type' => $intent['binding']['type'] ?? 'incident'] + ($historical ? ['tab' => 'operations'] : [])));
    return;
}

$type = $method === 'GET' ? ($_GET['type'] ?? null) : ($_POST['record_type'] ?? null);
$action = $method === 'GET' ? ($_GET['operation'] ?? null) : ($_POST['operation'] ?? null);
if (!is_string($type) || !isset(AdminPage::TYPES[$type]) || !is_string($action) || (!isset(SeriesOperation::ACTIONS[$action]) && $action !== HistoricalNumbering::KIND)
    || ($method === 'POST' && ($step !== 'prepare' || $_GET !== []))) {
    throw new AccessDeniedHttpException();
}

$supported = SeriesIntent::supportsPassword() && $manager->isSelectedStrategy(PasswordReAuthStrategy::class);
if ($historical) {
    $plan = $review = $error = null;
    $reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';
    try {
        $raw = $method === 'POST' ? ($_POST['upper'] ?? null) : ($_GET['upper'] ?? null);
        $upper = $raw === null && $method === 'GET' ? null : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($upper === false) {
            throw new InvalidArgumentException('Enter a positive upper native GLPI ID.');
        }
        $plan = HistoricalNumbering::preview($DB, $type, $upper);
        if ($method === 'POST') {
            if (!$supported) {
                throw new AccessDeniedHttpException();
            }
            if ($reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 240) {
                throw new InvalidArgumentException('Enter a reason of up to 240 characters.');
            }
            $digest = $_POST['digest'] ?? null;
            if (!is_string($digest) || !hash_equals($plan['digest'], $digest)) {
                throw new InvalidArgumentException('Records or numbering changed. Review the fresh preview.');
            }
            if ($plan['error'] === null && ($binding = SeriesIntent::binding($action, $type, $plan['digest'])) !== null) {
                $review = SeriesIntent::prepare($binding, ['upper' => $plan['upper']], $reason);
                $_SESSION[SeriesIntent::KEY] = $review;
            }
        }
    } catch (AccessDeniedHttpException $exception) {
        throw $exception;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable) {
        $error = 'Historical numbering could not be previewed. Review the installation and try again.';
    }
    Html::header('Historical Numbering', AdminAccess::url(), 'tools', strtolower(\GlpiPlugin\Customnumbering\ProfileAccessTab::class));
    HistoricalPage::render($type, $plan, $review, $reason, $error, $supported);
    Html::footer();
    return;
}

if ($action === 'reset_numbering') {
    $scope = $method === 'GET' ? ($_GET['scope'] ?? 'selected') : ($_POST['scope'] ?? 'selected');
    $draft = is_array($_POST['proposed'] ?? null) ? $_POST['proposed'] : [];
    $reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';
    $error = null;
    $plan = null;
    $review = null;
    $current = [];
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, 100)]]) ?: 1;
    $showReview = ($_GET['review'] ?? null) === '1';
    try {
        if ($method === 'GET' && $showReview) {
            if (!$supported || $intent === null || $intent['binding']['action'] !== $action
                || $intent['binding']['type'] !== $type || !SeriesIntent::matches($intent, $intent['id'], 'prepared')) {
                Html::redirect(AdminAccess::url(['type' => $type]));
                return;
            }
            $scope = count($intent['proposal']) === 1 ? 'selected' : 'all';
            $draft = $intent['proposal'];
            $reason = $intent['reason'];
        }
        if (!is_string($scope)) {
            throw new InvalidArgumentException('Choose a reset scope.');
        }
        $types = BulkReset::types($type, $scope);
        foreach ($types as $affected) {
            $current[$affected] = SeriesOperation::current($DB, $affected);
        }
        if ($method === 'POST' || $showReview) {
            if (!$supported) {
                throw new AccessDeniedHttpException();
            }
            if ($reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 240) {
                throw new InvalidArgumentException('Enter a reason of up to 240 characters.');
            }
            $proposals = $showReview ? $intent['proposal'] : BulkReset::proposals($types, $draft);
            $plan = BulkReset::preview($DB, $proposals, $page);
            $binding = SeriesIntent::binding($action, $type, $plan['digest']);
            if ($binding === null) {
                throw new AccessDeniedHttpException();
            }
            if ($showReview && $binding !== $intent['binding']) {
                throw new InvalidArgumentException('Records or numbering changed after review. Prepare a fresh reset preview.');
            }
            $review = $showReview ? $intent : SeriesIntent::prepare($binding, $proposals, $reason);
            $_SESSION[SeriesIntent::KEY] = $review;
        }
    } catch (AccessDeniedHttpException $exception) {
        AuditLog::rejection($DB, $actor, $type, 'access_denied', 'series_auth_method');
        throw $exception;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        if ($method === 'POST') {
            AuditLog::rejection($DB, $actor, $scope === 'all' ? null : $type, $action, 'reset_proposal_rejected');
        }
    } catch (Throwable) {
        $error = 'Numbering data could not be verified. Try again.';
    }
    Html::header('Reset Numbering', AdminAccess::url(), 'tools', strtolower(\GlpiPlugin\Customnumbering\ProfileAccessTab::class));
    AdminPage::bulkReset($type, $scope === 'all' ? 'all' : 'selected', $current, $draft, $reason, $review, $plan, $page, $supported, $error);
    Html::footer();
    return;
}

$error = null;
$current = null;
$review = null;
$draft = [];
$reason = '';
try {
    $current = SeriesOperation::current($DB, $type);
    if ($method === 'POST') {
        foreach (['prefix', 'digits', 'start_number', 'min_glpi_id', 'numbering_mode'] as $field) {
            if (is_string($_POST[$field] ?? null)) {
                $draft[$field] = $_POST[$field];
            }
        }
        $reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';
        $binding = SeriesIntent::binding($action, $type, SeriesOperation::revision($current));
        if (!$supported || $binding === null) {
            throw new AccessDeniedHttpException();
        }
        if ($reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 240) {
            throw new InvalidArgumentException('Enter a reason of up to 240 characters.');
        }
        $proposal = SeriesOperation::proposal($draft, $current);
        $retire = SeriesOperation::review($DB, $action, $current, $proposal);
        $review = SeriesIntent::prepare($binding, $proposal, $reason) + ['retire' => $retire];
        $_SESSION[SeriesIntent::KEY] = $review;
    }
} catch (AccessDeniedHttpException $exception) {
    AuditLog::rejection($DB, $actor, $type, 'access_denied', 'series_auth_method');
    throw $exception;
} catch (InvalidArgumentException $exception) {
    $error = $exception->getMessage();
    if ($method === 'POST') {
        AuditLog::rejection($DB, $actor, $type, $action, 'series_proposal_rejected');
    }
} catch (Throwable) {
    $error = 'Numbering data could not be verified. Try again.';
}

Html::header(SeriesOperation::ACTIONS[$action], AdminAccess::url(), 'tools',
    strtolower(\GlpiPlugin\Customnumbering\ProfileAccessTab::class));
AdminPage::series($type, $action, $current, $draft, $reason, $review, $supported, $error);
Html::footer();
