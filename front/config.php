<?php

/**
 * Custom Numbering — administrator settings and protected numbering.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

include __DIR__ . '/../../../inc/includes.php';

Session::checkRight(Config::$rightname, UPDATE);

global $DB, $CFG_GLPI;

$saveError = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // GLPI 12 sensitive configuration operation.
    \Glpi\Security\ReAuth\ReAuthManager::getInstance()
        ->checkReAuthenticationOrRedirect();

    try {
        // Display labels are independent of locked counters.
        if (($_POST['cn_action'] ?? null) === 'save_label') {
            require_once dirname(__DIR__) .
                '/src/TicketColumnLabel.php';

            $policy =
                \GlpiPlugin\Customnumbering\TicketColumnLabel::class;

            $values = [];

            foreach ([
                'ticket_column_label',
                'change_column_label',
                'problem_column_label',
            ] as $key) {
                if (
                    !isset($_POST[$key]) ||
                    !is_string($_POST[$key])
                ) {
                    throw new \InvalidArgumentException(
                        'All reference column names are required.'
                    );
                }

                $values[$key] = $policy::validate($_POST[$key]);
            }

            \Config::setConfigurationValues(
                'plugin:customnumbering',
                $values
            );

            foreach ($values as $key => $label) {
                $saved = \Config::getConfigurationValue(
                    'plugin:customnumbering',
                    $key
                );

                if ($saved !== $label) {
                    throw new \RuntimeException(
                        'Reference column names could not be saved.'
                    );
                }
            }

            \Session::addMessageAfterRedirect(
                'Reference column names saved successfully.'
            );

            \Html::redirect(
                rtrim((string) $CFG_GLPI['root_doc'], '/') .
                '/plugins/customnumbering/front/config.php'
            );
            exit;
        }

        if (($_POST['cn_action'] ?? null) !== 'save') {
            throw new \InvalidArgumentException(
                'Unsupported configuration action.'
            );
        }

        foreach (
            ['record_type', 'prefix', 'digits', 'start_number', 'min_glpi_id']
            as $field
        ) {
            if (
                !array_key_exists($field, $_POST) ||
                !is_string($_POST[$field])
            ) {
                throw new \InvalidArgumentException(
                    'Missing or invalid configuration field.'
                );
            }
        }

        if (
            array_key_exists('enabled', $_POST) &&
            $_POST['enabled'] !== '1'
        ) {
            throw new \InvalidArgumentException(
                'Invalid enabled setting.'
            );
        }

        $sourcePath = dirname(__DIR__) . '/src/';

        foreach ([
            'ReferenceFormatter.php',
            'ConfigurationValidator.php',
            'CounterPolicy.php',
            'ConfigurationConflictPolicy.php',
            'ConfigurationLockPolicy.php',
            'ConfigurationStore.php',
        ] as $file) {
            require_once $sourcePath . $file;
        }

        \GlpiPlugin\Customnumbering\ConfigurationStore::save(
            $DB,
            $_POST['record_type'],
            $_POST['prefix'],
            $_POST['digits'],
            $_POST['start_number'],
            isset($_POST['enabled']),
            $_POST['min_glpi_id']
        );

        Session::addMessageAfterRedirect(
            'Custom Numbering settings saved successfully.'
        );

        Html::redirect(
            rtrim((string) $CFG_GLPI['root_doc'], '/') .
            '/plugins/customnumbering/front/config.php'
        );
        exit;
    } catch (\InvalidArgumentException $exception) {
        $saveError = $exception->getMessage();
    } catch (\RuntimeException $exception) {
        $saveError = $exception->getMessage() ===
            'Configuration is busy. Please retry.'
                ? $exception->getMessage()
                : 'Unable to save configuration. Review the values and retry.';
    }
}

$types = [
    'incident' => ['Incident', 'INC-'],
    'request'  => ['Request', 'REQ-'],
    'change'   => ['Change', 'CHG-'],
    'problem'  => ['Problem', 'PRB-'],
];

$configs = [];

foreach ($DB->request([
    'FROM' => 'glpi_plugin_customnumbering_configs',
]) as $row) {
    $configs[$row['record_type']] = $row;
}

// Read the actual next sequence without modifying it.
$sequences = [];

foreach ($DB->request([
    'FROM' => 'glpi_plugin_customnumbering_sequences',
]) as $row) {
    $sequences[$row['record_type']] = $row;
}

$escape = static fn ($value): string => htmlspecialchars(
    (string) $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$rejectedAction = $saveError !== null ? ($_POST['cn_action'] ?? null) : null;
$rejectedType = $rejectedAction === 'save' ? ($_POST['record_type'] ?? null) : null;
$submittedValue = static function (string $field, string $current): string {
    $value = $_POST[$field] ?? null;
    return is_string($value) ? $value : $current;
};

Html::header(
    'Custom Numbering',
    $_SERVER['PHP_SELF'],
    'config',
    'plugins'
);

echo '<div id="cn-config" class="container-fluid py-4">';

echo '<div class="mb-4">';
echo '<h2 class="mb-2">Custom Numbering</h2>';
echo '<p class="text-muted mb-0">';
echo 'Configure references independently for each GLPI record type.';
echo '</p>';
echo '</div>';

echo '<div class="alert alert-info" role="status">';
echo '<strong>Protected numbering.</strong> ';
echo 'Set the initial sequence and minimum GLPI record ID before numbering begins. ';
echo 'After the first reference, these settings are permanently locked. ';
echo 'Enable/Disable remains editable.';
echo '</div>';

if ($saveError !== null) {
    echo '<div class="alert alert-danger" role="alert">';
    echo $escape($saveError);
    echo '</div>';
}

// Native reference column display preferences.
require_once dirname(__DIR__) . '/src/TicketColumnLabel.php';

$columnPolicy =
    \GlpiPlugin\Customnumbering\TicketColumnLabel::class;

$displayColumns = [
    ['Ticket', 'ticket_column_label', 'Incident / Request', 'ticket'],
    ['Change', 'change_column_label', 'Change', 'change'],
    ['Problem', 'problem_column_label', 'Problem', 'problem'],
];

echo '<form method="post" action="" ';
echo 'class="card shadow-sm mb-4">';
echo '<input type="hidden" name="cn_action" value="save_label">';

echo '<div class="card-header bg-transparent">';
echo '<h3 class="h4 mb-0">Reference column display</h3>';
echo '</div>';

echo '<div class="card-body">';
echo '<div class="row g-3">';

foreach ($displayColumns as [$itemType, $field, $label, $id]) {
    $value = $columnPolicy::currentFor($itemType);
    if ($rejectedAction === 'save_label') {
        $value = $submittedValue($field, $value);
    }

    $inputId = 'cn-' . $id . '-column-label';

    echo '<div class="col-12 col-lg-4">';
    echo '<label class="form-label" for="' .
        $escape($inputId) . '">';
    echo $escape($label) . ' column name';
    echo '</label>';

    echo '<input class="form-control" type="text" ';
    echo 'id="' . $escape($inputId) . '" ';
    echo 'name="' . $escape($field) . '" ';
    echo 'maxlength="40" required ';
    echo 'value="' . $escape($value) . '">';
    echo '</div>';
}

echo '</div>';

echo '<div class="form-text mt-3">';
echo 'These names affect native GLPI list columns only. ';
echo 'Existing references, internal IDs and numbering ';
echo 'sequences are never changed.';
echo '</div>';

echo '<div class="mt-3">';
echo '<button type="submit" class="btn btn-primary">';
echo 'Save column names';
echo '</button>';
echo '</div>';

echo '</div>';
echo '</form>';

echo '<div class="row g-4">';

foreach ($types as $key => [$label, $defaultPrefix]) {
    $config = $configs[$key] ?? null;
    $saved = $config !== null;

    $prefix = (string) ($config['prefix'] ?? $defaultPrefix);
    $digits = (string) ($config['digits'] ?? '6');
    $start = (string) ($config['start_number'] ?? '1');
    $minimumId = (string) ($config['min_glpi_id'] ?? '1');
    $enabled = $saved && (bool) $config['is_enabled'];

    // Database history determines the lock state.
    // Backend protection remains authoritative.
    $locked = $DB->request([
        'FROM' => 'glpi_plugin_customnumbering_references',
        'WHERE' => ['record_type' => $key],
        'LIMIT' => 1,
    ])->current() !== null;

    $preview = $prefix . str_pad(
        $start,
        (int) $digits,
        '0',
        STR_PAD_LEFT
    );

    $savedNextPreview = null;
    $savedNextNumber = (string) (
        $sequences[$key]['next_number'] ?? ''
    );

    if (
        $saved &&
        preg_match(
            '/\\A[1-9][0-9]{0,17}\\z/D',
            $savedNextNumber
        ) === 1 &&
        strlen($savedNextNumber) <= (int) $digits
    ) {
        $savedNextPreview = $prefix . str_pad(
            $savedNextNumber,
            (int) $digits,
            '0',
            STR_PAD_LEFT
        );
    }

    // Once assigned, display the saved next counter.
    if ($locked) {
        $preview = $savedNextPreview ?? 'Sequence unavailable';
    }

    // Use submitted values only for editable inputs, after computing the stored preview.
    if ($rejectedType === $key) {
        if (!array_key_exists('enabled', $_POST)) {
            $enabled = false;
        } elseif ($_POST['enabled'] === '1') {
            $enabled = true;
        }

        if (!$locked) {
            $prefix = $submittedValue('prefix', $prefix);
            $digits = $submittedValue('digits', $digits);
            $start = $submittedValue('start_number', $start);
            $minimumId = $submittedValue('min_glpi_id', $minimumId);
        }
    }

    echo '<div class="col-12 col-xl-6">';
    echo '<form method="post" action="" ';
    echo 'class="card h-100 shadow-sm cn-panel" ';
    echo 'data-cn-type="' . $escape($key) . '" ';
    echo 'data-cn-locked="' . ($locked ? '1' : '0') . '" ';
    echo 'data-cn-next="' . $escape($savedNextNumber) . '" ';
    echo 'data-cn-max-id="' . $escape(PHP_INT_MAX) . '">';

    echo '<input type="hidden" name="cn_action" value="save">';
    echo '<input type="hidden" name="record_type" ';
    echo 'value="' . $escape($key) . '">';

    echo '<div class="card-header bg-transparent">';
    echo '<div class="d-flex justify-content-between align-items-center">';
    echo '<h3 class="h4 mb-0">' . $escape($label) . '</h3>';

    if ($locked) {
        echo '<span class="badge bg-secondary">Locked</span>';
    } elseif ($saved) {
        echo '<span class="badge bg-success">Configured</span>';
    } else {
        echo '<span class="badge bg-secondary">Not configured</span>';
    }

    echo '</div></div>';

    echo '<div class="card-body">';

    if ($locked) {
        echo '<div class="alert alert-secondary small py-2">';
        echo 'Numbering has begun. Prefix, width, starting GLPI ID ';
        echo 'and initial sequence are permanently read-only. ';
        echo 'Issued references cannot be reset or renumbered.';
        echo '</div>';
    }

    echo '<div class="form-check form-switch mb-4">';
    echo '<input class="form-check-input cn-enabled" ';
    echo 'type="checkbox" role="switch" ';
    echo 'name="enabled" value="1" ';
    echo 'id="cn-' . $key . '-enabled"';
    if ($enabled) {
        echo ' checked';
    }
    echo '>';
    echo '<label class="form-check-label" ';
    echo 'for="cn-' . $key . '-enabled">';
    echo 'Enable numbering for ' . $escape($label);
    echo '</label></div>';

    echo '<div class="row g-3">';

    echo '<div class="col-12 col-md-6">';
    echo '<label class="form-label" ';
    echo 'for="cn-' . $key . '-prefix">Prefix</label>';
    echo '<input class="form-control cn-prefix" type="text" ';
    echo 'name="prefix" ';
    echo 'id="cn-' . $key . '-prefix" maxlength="32" ';
    echo 'value="' . $escape($prefix) . '"';
    echo $locked ? ' readonly aria-readonly="true">' : '>';
    echo '<div class="form-text">Letters, numbers, . _ / -</div>';
    echo '</div>';

    echo '<div class="col-6 col-md-6">';
    echo '<label class="form-label" ';
    echo 'for="cn-' . $key . '-digits">Number width</label>';
    echo '<input class="form-control cn-digits" type="text" ';
    echo 'name="digits" ';
    echo 'inputmode="numeric" maxlength="2" ';
    echo 'id="cn-' . $key . '-digits" ';
    echo 'value="' . $escape($digits) . '"';
    echo $locked ? ' readonly aria-readonly="true">' : '>';
    echo '<div class="form-text">1 to 18</div>';
    echo '</div>';

    echo '<div class="col-12 col-md-6">';
    echo '<label class="form-label" ';
    echo 'for="cn-' . $key . '-start">Initial sequence number</label>';
    echo '<input class="form-control cn-start" type="text" ';
    echo 'name="start_number" ';
    echo 'inputmode="numeric" maxlength="18" ';
    echo 'id="cn-' . $key . '-start" ';
    echo 'value="' . $escape($start) . '"';
    echo $locked ? ' readonly aria-readonly="true">' : '>';
    echo '<div class="form-text">First custom reference number.</div>';
    echo '</div>';

    echo '<div class="col-12 col-md-6">';
    echo '<label class="form-label" ';
    echo 'for="cn-' . $key . '-minimum">Start from GLPI ID</label>';
    echo '<input class="form-control cn-min-glpi-id" type="text" ';
    echo 'name="min_glpi_id" inputmode="numeric" maxlength="19" ';
    echo 'id="cn-' . $key . '-minimum" ';
    echo 'value="' . $escape($minimumId) . '"';
    echo $locked ? ' readonly aria-readonly="true">' : '>';
    echo '<div class="form-text">Minimum ID for newly created GLPI records. ';
    echo 'Existing records are not backfilled.</div>';
    echo '</div>';

    echo '</div>';

    echo '<div class="bg-body-tertiary border rounded p-3 mt-4">';
    echo '<div class="small text-muted mb-1">';
    echo $locked ? 'Next reference preview' : 'Initial reference preview';
    echo '</div>';
    echo '<div class="fs-3 fw-semibold text-break cn-preview" ';
    echo 'aria-live="polite">' . $escape($preview) . '</div>';
    echo '<div class="small text-muted cn-state">';
    echo $locked
        ? ($enabled ? 'Enabled — settings locked' : 'Disabled — settings locked')
        : ($enabled ? 'Enabled — setup editable' : 'Disabled — setup editable');
    echo '</div>';
    echo '<div class="small text-danger cn-warning mt-2" ';
    echo 'role="status" hidden></div>';


    echo '</div>';

    echo '</div>';

    echo '<div class="card-footer bg-transparent ';
    echo 'd-flex justify-content-between align-items-center">';
    echo '<span class="small text-muted">';
    echo $locked ? 'Numbering setup permanently locked'
        : ($saved ? 'Loaded from database' : 'Suggested defaults');
    echo '</span>';
    echo '<button type="submit" class="btn btn-primary">';
    echo 'Save settings';
    echo '</button></div>';

    echo '</form></div>';
}

echo '</div>';
echo '</div>';

$scriptUrl = rtrim(
    (string) ($CFG_GLPI['root_doc'] ?? ''),
    '/'
) . '/plugins/customnumbering/js/config-preview.js';

echo '<script src="' . $escape($scriptUrl) . '" defer></script>';

Html::footer();
