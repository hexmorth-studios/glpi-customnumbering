<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Security\ReAuth\ReAuthManager;
use GlpiPlugin\Customnumbering\AdminAccess;
use GlpiPlugin\Customnumbering\AdminPage;
use GlpiPlugin\Customnumbering\AuditLog;
use GlpiPlugin\Customnumbering\ConfigurationStore;
use GlpiPlugin\Customnumbering\StorageSchema;
use GlpiPlugin\Customnumbering\TicketColumnLabel;

include __DIR__ . '/../../../inc/includes.php';
global $DB;

foreach (['StorageSchema', 'AdminAccess', 'AdminPage', 'AuditLog', 'ConfigurationStore',
    'ConfigurationValidator', 'ConfigurationConflictPolicy', 'ConfigurationLockPolicy',
    'CounterPolicy', 'ReferenceFormatter', 'SeriesStatistics', 'OperationJournal', 'TicketColumnLabel'] as $class) {
    require_once dirname(__DIR__) . '/src/' . $class . '.php';
}

Session::checkCentralAccess();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$tabs = array_filter(AdminPage::TABS, static fn ($key) => AdminAccess::allowed($key), ARRAY_FILTER_USE_KEY);
$columnPanelRequested = ($_GET['panel'] ?? null) === 'reference-columns';
$tab = $_GET['tab'] ?? ($method === 'POST' || $columnPanelRequested ? 'configuration' : array_key_first($tabs));
$actor = (int) Session::getLoginUserID();
if (!is_string($tab) || !isset($tabs[$tab]) || !in_array($method, ['GET', 'POST'], true)
    || ($method === 'POST' && $tab !== 'configuration')) {
    AuditLog::rejection($DB, $actor, null, 'access_denied', 'route_permission');
    throw new AccessDeniedHttpException();
}

if ($method === 'POST') {
    Session::checkRight(Config::$rightname, UPDATE);
}
if ($tab === 'configuration' || $tab === 'audit') {
    ReAuthManager::getInstance()->checkReAuthenticationOrRedirect();
}

$error = null;
$draft = [];
$type = $_GET['type'] ?? 'incident';
if (!is_string($type) || !isset(AdminPage::TYPES[$type])) {
    $type = 'incident';
}
$showColumnLabels = $tab === 'configuration' && $columnPanelRequested;

if ($method === 'POST') {
    $action = $_POST['cn_action'] ?? null;
    $showColumnLabels = $action === 'save_label';
    $submittedType = $_POST['record_type'] ?? null;
    $validType = is_string($submittedType) && isset(AdminPage::TYPES[$submittedType]) ? $submittedType : null;
    if ($action === 'save' && $validType !== null) {
        $type = $validType;
    }
    try {
        StorageSchema::requireReady($DB);
        if ($action === 'save_label') {
            $values = [];
            foreach (array_keys(StorageSchema::LABELS) as $name) {
                if (!is_string($_POST[$name] ?? null)) {
                    throw new InvalidArgumentException('All reference column names are required.');
                }
                $values[$name] = $_POST[$name];
            }
            TicketColumnLabel::saveAll($DB, $values, $actor);
            Session::addMessageAfterRedirect('Reference column names saved successfully.');
        } elseif ($action === 'save' && $validType !== null) {
            $saved = $DB->request(['FROM' => StorageSchema::CONFIGS, 'WHERE' => ['record_type' => $type]])->current();
            if ($saved === null) {
                throw new RuntimeException('Numbering settings unavailable.');
            }
            $fields = ['prefix', 'digits', 'start_number', 'numbering_mode'];
            $hasDraft = array_intersect($fields, array_keys($_POST)) !== [] || array_key_exists('min_glpi_id', $_POST);
            $values = [];
            foreach ($fields as $field) {
                $value = $hasDraft ? ($_POST[$field] ?? null) : (string) $saved[$field];
                if (!is_string($value)) {
                    throw new InvalidArgumentException('Missing or invalid configuration field.');
                }
                $values[$field] = $value;
            }
            if (!in_array($values['numbering_mode'], StorageSchema::MODES, true)) {
                throw new InvalidArgumentException('Select a numbering mode.');
            }
            $minimum = $hasDraft && $values['numbering_mode'] === StorageSchema::ADVANCED
                ? ($_POST['min_glpi_id'] ?? null) : (string) $saved['min_glpi_id'];
            if (!is_string($minimum)) {
                throw new InvalidArgumentException('Enter the minimum native GLPI ID for Advanced mode.');
            }
            if (array_key_exists('enabled', $_POST) && $_POST['enabled'] !== '1') {
                throw new InvalidArgumentException('Invalid enabled setting.');
            }
            ConfigurationStore::save(
                $DB,
                $type,
                $values['prefix'],
                $values['digits'],
                $values['start_number'],
                isset($_POST['enabled']),
                $minimum,
                $values['numbering_mode'],
                $actor
            );
            Session::addMessageAfterRedirect('Custom Numbering settings saved successfully.');
        } else {
            throw new InvalidArgumentException('Missing or invalid configuration field.');
        }
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        $code = 'invalid_settings';
    } catch (Throwable) {
        $error = 'Unable to save configuration. Review the values and retry.';
        $code = 'save_failed';
    }
    if ($error === null) {
        Html::redirect(AdminAccess::url(($showColumnLabels ? ['panel' => 'reference-columns'] : []) + ['type' => $type]));
        exit;
    }
    if (($action === 'save' && $validType !== null) || $action === 'save_label') {
        $draft = $_POST;
    }
    AuditLog::rejection(
        $DB,
        $actor,
        $validType,
        $action === 'save_label' ? 'column_labels_rejected' : 'configuration_rejected',
        $code
    );
}

Html::header('Custom Numbering', AdminAccess::url(), 'tools', strtolower(\GlpiPlugin\Customnumbering\ProfileAccessTab::class));
AdminPage::render($DB, $tabs, $tab, $type, $showColumnLabels, $error, $draft, $_GET);
Html::footer();
