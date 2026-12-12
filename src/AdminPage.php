<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DateTimeImmutable;
use DateTimeZone;
use DBmysql;
use Html;
use Throwable;

final class AdminPage
{
    public const TABS = [
        'configuration' => ['Configuration', 'ti-adjustments'],
        'operations' => ['Operations', 'ti-stack'],
        'audit' => ['Audit Logs', 'ti-list-details'],
    ];
    public const TYPES = [
        'incident' => ['Incident', 'ti-ticket'],
        'request' => ['Request', 'ti-shopping-cart'],
        'change' => ['Change', 'ti-arrows-exchange'],
        'problem' => ['Problem', 'ti-alert-triangle'],
    ];
    private const MODES = [
        'include_existing' => ['Include existing records', 'Number eligible new records while enabled. Assigning references to existing records requires a separately previewed and approved Historical Numbering operation.'],
        'new_only' => ['New records only', 'Number eligible records created while numbering is enabled. Existing records stay outside automatic numbering.'],
        'advanced' => ['Advanced minimum native GLPI ID', 'Number new records while enabled when their native GLPI ID meets or exceeds the minimum. This threshold is independent of the custom sequence.'],
    ];
    private const LABELS = [
        'ticket_column_label' => 'Ticket',
        'change_column_label' => 'Change',
        'problem_column_label' => 'Problem',
    ];

    public static function render(DBmysql $db, array $tabs, string $tab, string $type, bool $showColumnLabels, ?string $error, array $draft, array $query): void
    {
        global $CFG_GLPI;
        $assets = rtrim($CFG_GLPI['root_doc'] ?? '', '/') . '/plugins/customnumbering/';
        ?>
        <div class="container-fluid cn-admin" id="cn-admin">
            <div class="cn-page-title d-flex align-items-center gap-2 mb-3">
                <span class="cn-title-icon" aria-hidden="true"><i class="ti ti-hash"></i></span>
                <div>
                    <h1 class="h2 mb-0">Custom Numbering</h1>
                    <p class="text-secondary mb-0">Manage custom references for incidents, requests, changes and problems.</p>
                </div>
            </div>
            <nav class="nav nav-tabs cn-tabs mb-3" aria-label="Custom Numbering">
                <?php foreach ($tabs as $key => [$label, $icon]) : ?>
                    <a class="nav-link<?= $tab === $key ? ' active' : '' ?>"
                        <?= $tab === $key ? 'aria-current="page"' : '' ?>
                        href="<?= self::e(AdminAccess::url(['tab' => $key, 'type' => $type])) ?>">
                        <i class="ti <?= self::e($icon) ?>" aria-hidden="true"></i><?= self::e($label) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <?php if ($error !== null) : ?>
                <div class="alert alert-danger" role="alert"><?= self::e($error) ?></div>
            <?php endif; ?>
            <?php try {
                if (!StorageSchema::isReady($db)) {
                    echo '<div class="alert alert-warning" role="status">Numbering data is unavailable. Check the plugin installation before making changes.</div>';
                } elseif ($tab === 'audit') {
                    self::audit($db, $query);
                } else {
                    $configs = [];
                    if ($tab === 'configuration') {
                        foreach ($db->request(['FROM' => StorageSchema::CONFIGS]) as $config) {
                            $configs[$config['record_type']] = $config;
                        }
                    }
                    $stats = $showColumnLabels ? [] : SeriesStatistics::current($db, $type);
                    // Read all data for a view before rendering it to avoid a partial layout on failure.
                    $operations = $tab === 'operations' ? OperationJournal::operationsFor($db, $type) : [];
                    $series = $tab === 'operations' ? iterator_to_array($db->request([
                        'FROM' => StorageSchema::SERIES, 'WHERE' => ['record_type' => $type],
                        'ORDER' => ['retired_at', 'id DESC'], 'LIMIT' => 50,
                    ]), false) : [];
                    ?>
                    <div class="cn-workspace">
                        <?php self::selector($type, $tab, $configs, $showColumnLabels); ?>
                        <div class="cn-content">
                            <?php if ($showColumnLabels) {
                                self::columnLabels($draft, $type);
                            } elseif ($tab === 'configuration') {
                                $canManageSeries = $stats['status'] === 'available' && AdminAccess::canManageSeries($db);
                                self::configuration($type, $configs[$type] ?? null, $stats, $draft, isset($tabs['operations']), $canManageSeries);
                                if ($canManageSeries) {
                                    self::seriesActions($type);
                                }
                            } else {
                                self::operations($type, $stats, $series, $operations, AdminAccess::canRunHistorical($db));
                            } ?>
                        </div>
                    </div>
                <?php }
            } catch (Throwable) {
                echo '<div class="alert alert-warning" role="alert">Custom Numbering data could not be loaded. Try again.</div>';
            } ?>
        </div>
        <script src="<?= self::e($assets . 'js/config-preview.js?v=' . PLUGIN_CUSTOMNUMBERING_VERSION) ?>" defer></script>
        <?php
    }

    public static function series(
        string $type, string $action, ?array $current, array $draft, string $reason, ?array $review, bool $supported, ?string $error
    ): void {
        global $CFG_GLPI;
        $label = SeriesOperation::ACTIONS[$action];
        $back = AdminAccess::url(['type' => $type]);
        $target = AdminAccess::seriesUrl();
        ?>
        <main class="container-fluid cn-admin" id="cn-admin">
            <div class="card">
                <div class="card-header cn-panel-heading">
                    <h1 class="h2 mb-0"><?= self::e($label . ' — ' . self::TYPES[$type][0]) ?></h1>
                </div>
                <div class="card-body">
                    <?php if ($error !== null) : ?><div class="alert alert-danger" role="alert"><?= self::e($error) ?></div><?php endif; ?>
                    <p>Choose a distinct prefix for a new numbering convention or period, such as a calendar or financial year.</p>
                    <p>Existing issued and reserved references and native GLPI IDs will remain unchanged. The operation is recorded in Audit Logs.</p>
                    <?php if (!$supported) : ?>
                        <div class="alert alert-warning" role="status">This operation requires GLPI password confirmation. It is unavailable for this sign-in method.</div>
                    <?php endif; ?>
                    <?php if ($current !== null) : ?>
                        <div class="cn-series-comparison">
                            <?php self::seriesSummary('Current configuration', $current); ?>
                            <?php if ($review !== null) {
                                self::seriesSummary('Proposed configuration', $review['proposal'], proposed: true);
                            } ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($review !== null) : ?>
                        <p class="mt-3">The current series will be retired with its final counter. The replacement will start at the proposed initial sequence.</p>
                        <p class="text-break"><strong>Reason</strong> <?= self::e($review['reason']) ?></p>
                        <form method="post" action="<?= self::e($target) ?>">
                            <input type="hidden" name="intent" value="<?= self::e($review['id']) ?>">
                            <label class="form-check mt-3">
                                <input class="form-check-input" type="checkbox" name="acknowledge" value="1" required>
                                <span class="form-check-label">I confirm this change for <?= self::e(self::TYPES[$type][0]) ?>. Existing references remain unchanged and the change is audited.</span>
                            </label>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <button class="btn btn-primary cn-series-submit" type="submit" name="action" value="confirm">Verify with GLPI</button>
                                <button class="btn btn-outline-secondary" type="submit" name="action" value="cancel" formnovalidate>Cancel</button>
                            </div>
                        </form>
                    <?php elseif ($supported && $current !== null && !$current['historical_outstanding']) : ?>
                        <?php
                        $values = $draft + $current;
                        try {
                            $normalized = SeriesOperation::proposal(array_map('strval', array_intersect_key($values,
                                array_flip(['prefix', 'digits', 'start_number', 'min_glpi_id', 'numbering_mode']))), $current);
                            $next = ReferenceFormatter::format($normalized['prefix'], $normalized['start_number'], $normalized['digits']);
                        } catch (\InvalidArgumentException) {
                            $next = 'Invalid draft';
                        }
                        ?>
                        <form class="cn-settings mt-3" method="post" action="<?= self::e($target) ?>"
                            data-series-proposal="1" data-locked="0" data-available="1"
                            data-enabled="<?= (int) $current['is_enabled'] ?>" data-max-id="<?= PHP_INT_MAX ?>">
                            <input type="hidden" name="action" value="prepare">
                            <input type="hidden" name="operation" value="<?= self::e($action) ?>">
                            <input type="hidden" name="record_type" value="<?= self::e($type) ?>">
                            <h2 class="h4">Proposed configuration</h2>
                            <?php self::configurationFields($type, $values, false); ?>
                            <?php self::configurationHelp($values, false); ?>
                            <div class="cn-summary-tile my-3" aria-live="polite" aria-atomic="true">
                                <span class="form-label">Next reference preview</span>
                                <strong id="cn-draft-preview" class="cn-reference cn-reference-draft"><?= self::e($next) ?></strong>
                                <span class="text-secondary" id="cn-draft-state"><?= $current['is_enabled'] ? 'Preview only' : 'Preview only · numbering disabled' ?></span>
                                <span class="text-danger" id="cn-preview-warning" hidden></span>
                            </div>
                            <label class="form-label" for="cn-series-reason">Reason</label>
                            <textarea class="form-control" id="cn-series-reason" name="reason" maxlength="240" required><?= self::e($reason) ?></textarea>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <button class="btn btn-primary cn-series-submit" type="submit">Review <?= self::e($label) ?></button>
                                <a class="btn btn-outline-secondary" href="<?= self::e($back) ?>">Cancel</a>
                            </div>
                        </form>
                    <?php else : ?>
                        <?php if ($current['historical_outstanding'] ?? false) : ?>
                            <div class="alert alert-warning" role="status">A confirmed historical operation is still outstanding for this record type.</div>
                        <?php endif; ?>
                        <a class="btn btn-outline-secondary" href="<?= self::e($back) ?>">Return to Configuration</a>
                    <?php endif; ?>
                </div>
            </div>
        </main>
        <script src="<?= self::e(rtrim($CFG_GLPI['root_doc'] ?? '', '/') . '/plugins/customnumbering/js/config-preview.js?v=' . PLUGIN_CUSTOMNUMBERING_VERSION) ?>" defer></script>
        <?php
    }

    public static function bulkReset(
        string $type, string $scope, array $current, array $draft, string $reason, ?array $review,
        ?array $plan, int $page, bool $supported, ?string $error
    ): void {
        $target = AdminAccess::seriesUrl();
        $back = AdminAccess::url(['type' => $type]);
        $base = ['operation' => 'reset_numbering', 'type' => $type];
        ?>
        <main class="container-fluid cn-admin" id="cn-admin">
            <section class="card" aria-labelledby="cn-reset">
                <div class="card-header"><h1 class="h2 mb-0" id="cn-reset">Reset Numbering</h1></div>
                <div class="card-body">
                    <p>Reassign references to eligible existing records in native GLPI ID order. Numbering will be enabled in Include existing mode for each affected type.</p>
                    <p>Each reset can affect up to <?= self::e(self::formatCount((string) BulkReset::MAX_AFFECTED_RECORDS)) ?>
                        records across the selected scope. This limit protects GLPI availability during an atomic reset.
                        Rehearse on representative deployment resources and use a maintenance window even within the limit.</p>
                    <div class="alert alert-warning">Previously issued references can change. External emails, reports and integrations will not be updated automatically. Native GLPI IDs stay the same.</div>
                    <?php if ($error !== null) : ?><div class="alert alert-danger" role="alert"><?= self::e($error) ?></div><?php endif; ?>
                    <?php if (!$supported) : ?>
                        <p role="status">This operation requires GLPI password confirmation. It is unavailable for this sign-in method.</p>
                    <?php elseif ($review !== null && $plan !== null) : ?>
                        <?php $total = $plan['count']; ?>
                        <h2 class="h3">Review Reset Numbering</h2>
                        <p><?= $scope === 'all' ? 'All four record types. Reclassified records will use their current GLPI type.'
                            : 'Selected record type only. Reclassified records with references from another type keep their existing references.' ?></p>
                        <p><?= self::e(self::formatCount((string) $total)) ?> affected records. Capacity and reference availability have been checked.</p>
                        <div class="cn-series-comparison mb-3">
                            <?php foreach ($plan['stats'] as $affected => $stats) : ?>
                                <?php $proposal = $review['proposal'][$affected]; ?>
                                <section class="cn-summary-tile cn-proposed-series">
                                    <h3 class="h4"><?= self::e(self::TYPES[$affected][0]) ?></h3>
                                    <dl class="cn-series-definition mb-0">
                                        <?php foreach ([
                                            'Custom prefix' => $proposal['prefix'] === '' ? 'Numeric only' : $proposal['prefix'],
                                            'Number width' => $proposal['digits'], 'Initial sequence number' => $proposal['start_number'],
                                            'Affected records' => self::formatCount((string) $stats['count']),
                                            'Excluded reclassified records' => self::formatCount((string) $stats['excluded_reclassified']),
                                            'First proposed reference' => $stats['first'] ?? '—',
                                            'Last proposed reference' => $stats['last'] ?? '—',
                                            'Next available reference' => $stats['next_reference'],
                                            'Available capacity after reset' => self::formatCount((string) $stats['remaining']),
                                        ] as $label => $value) : ?>
                                            <dt><?= self::e($label) ?></dt><dd><?= self::e($value) ?></dd>
                                        <?php endforeach; ?>
                                    </dl>
                                    <?php if ($stats['excluded_reclassified'] > 0) : ?>
                                        <p class="mt-2 mb-0"><?= self::e(BulkReset::RECLASSIFIED_EXCLUSION_REASON) ?></p>
                                    <?php endif; ?>
                                </section>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($total > 0) : ?>
                            <?php self::referenceMappings($plan['mappings']); ?>
                            <?php if ($total > 100) : ?>
                                <nav class="d-flex flex-wrap gap-2" aria-label="Preview mapping pages">
                                    <?php $params = $base + ['review' => '1']; ?>
                                    <?php if ($page > 1) : ?>
                                        <a class="btn btn-outline-secondary" href="<?= self::e(AdminAccess::seriesUrl($params + ['page' => 1])) ?>">First mappings</a>
                                        <a class="btn btn-outline-secondary" href="<?= self::e(AdminAccess::seriesUrl($params + ['page' => $page - 1])) ?>">Previous mappings</a>
                                    <?php endif; ?>
                                    <?php if ($page * 100 < $total) : ?>
                                        <a class="btn btn-outline-secondary" href="<?= self::e(AdminAccess::seriesUrl($params + ['page' => $page + 1])) ?>">Next mappings</a>
                                    <?php endif; ?>
                                </nav>
                            <?php endif; ?>
                        <?php endif; ?>
                        <p class="text-break mt-3"><strong>Reason</strong> <?= self::e($reason) ?></p>
                        <form method="post" action="<?= self::e($target) ?>">
                            <input type="hidden" name="intent" value="<?= self::e($review['id']) ?>">
                            <label class="form-check mt-3">
                                <input class="form-check-input" type="checkbox" name="acknowledge" value="1" required>
                                <span class="form-check-label">I acknowledge that existing references can change and external copies will need to be updated separately.</span>
                            </label>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <button class="btn btn-primary cn-series-submit" type="submit" name="action" value="confirm">Verify with GLPI</button>
                                <button class="btn btn-outline-secondary" type="submit" name="action" value="cancel" formnovalidate>Cancel</button>
                            </div>
                        </form>
                    <?php else : ?>
                        <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Reset scope">
                            <?php foreach (['selected' => 'Reset ' . self::TYPES[$type][0] . ' only', 'all' => 'Reset all four record types'] as $choice => $label) : ?>
                                <a class="btn btn-outline-secondary cn-series-action"
                                    <?= $scope === $choice ? 'aria-current="page"' : '' ?>
                                    href="<?= self::e(AdminAccess::seriesUrl($base + ['scope' => $choice])) ?>"><?= self::e($label) ?></a>
                            <?php endforeach; ?>
                        </nav>
                        <?php $blocked = array_filter($current, static fn ($row) => (bool) $row['historical_outstanding']); ?>
                        <?php if ($blocked !== []) : ?>
                            <p class="alert alert-warning" role="status">A confirmed historical operation is still outstanding for
                                <?= self::e(implode(', ', array_map(static fn ($key) => self::TYPES[$key][0], array_keys($blocked)))) ?>.</p>
                        <?php elseif (count($current) === ($scope === 'all' ? 4 : 1)) : ?>
                            <form method="post" action="<?= self::e($target) ?>">
                                <input type="hidden" name="action" value="prepare">
                                <input type="hidden" name="operation" value="reset_numbering">
                                <input type="hidden" name="record_type" value="<?= self::e($type) ?>">
                                <input type="hidden" name="scope" value="<?= self::e($scope) ?>">
                                <div class="cn-series-comparison mb-3">
                                    <?php foreach ($current as $affected => $saved) : ?>
                                        <fieldset class="cn-summary-tile">
                                            <legend class="h4"><?= self::e(self::TYPES[$affected][0]) ?></legend>
                                            <?php foreach ([
                                                'prefix' => ['Custom prefix', 32], 'digits' => ['Number width', 2],
                                                'start_number' => ['Initial sequence number', 18],
                                            ] as $field => [$label, $length]) : ?>
                                                <?php
                                                $value = $draft[$affected][$field] ?? $saved[$field];
                                                self::field($label, "cn-reset-$affected-$field", "proposed[$affected][$field]",
                                                    is_string($value) || is_int($value) ? $value : $saved[$field], $length, false);
                                                ?>
                                            <?php endforeach; ?>
                                        </fieldset>
                                    <?php endforeach; ?>
                                </div>
                                <label class="form-label" for="cn-reset-reason">Reason</label>
                                <textarea class="form-control" id="cn-reset-reason" name="reason" maxlength="240" required><?= self::e($reason) ?></textarea>
                                <button class="btn btn-primary cn-series-submit mt-3" type="submit">Review Reset Numbering</button>
                                <a class="btn btn-outline-secondary mt-3" href="<?= self::e($back) ?>">Cancel</a>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if (!$supported || ($review === null && (count($current) !== ($scope === 'all' ? 4 : 1) || ($blocked ?? []) !== []))) : ?>
                        <a class="btn btn-outline-secondary" href="<?= self::e($back) ?>">Return to Configuration</a>
                    <?php endif; ?>
                </div>
            </section>
        </main>
        <?php
    }

    private static function referenceMappings(array $rows): void
    {
        ?>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Reference mappings">
            <table class="table table-vcenter">
                <thead><tr><th scope="col">Record type</th><th scope="col">Native GLPI ID</th>
                    <th scope="col">Previous reference</th><th scope="col">New reference</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr><td><?= self::e(self::TYPES[$row['record_type']][0]) ?></td>
                            <td><?= self::e($row['items_id']) ?></td>
                            <td><?= self::e($row['old_reference'] ?? 'Unnumbered') ?></td>
                            <td><?= self::e($row['new_reference']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }


    private static function seriesSummary(string $label, array $config, bool $proposed = false): void
    {
        $number = (int) ($config['next_number'] ?? $config['start_number']);
        $digits = (int) $config['digits'];
        $preview = $number === 10 ** $digits ? 'Exhausted' : ReferenceFormatter::format($config['prefix'], $number, $digits);
        ?>
        <section class="cn-summary-tile<?= $proposed ? ' cn-proposed-series' : '' ?>">
            <h2 class="h4 mb-2"><?= self::e($label) ?></h2>
            <dl class="cn-series-definition mb-0">
                <?php foreach ([
                    'Series' => isset($config['active_series_id']) ? '#' . $config['active_series_id'] : null,
                    'Custom prefix' => $config['prefix'] === '' ? 'Numeric only' : $config['prefix'],
                    'Number width' => $digits, 'Initial sequence number' => $config['start_number'],
                    'Numbering mode' => self::MODES[$config['numbering_mode']][0] ?? 'Unavailable',
                    'Minimum native GLPI ID' => $config['numbering_mode'] === StorageSchema::ADVANCED ? $config['min_glpi_id'] : 'Not applicable',
                    'Numbering' => $config['is_enabled'] ? 'Enabled' : 'Disabled',
                    'Next reference preview' => $preview,
                ] as $name => $value) : ?>
                    <?php if ($value !== null) : ?><dt><?= self::e($name) ?></dt><dd><?= self::e($value) ?></dd><?php endif; ?>
                <?php endforeach; ?>
            </dl>
        </section>
        <?php
    }

    private static function seriesActions(string $type): void
    {
        ?>
        <section class="card mt-3" aria-labelledby="cn-series-actions">
            <div class="card-header"><h2 class="h3 mb-0" id="cn-series-actions">Numbering series actions</h2></div>
            <div class="card-body cn-series-comparison">
                <div class="cn-summary-tile">
                    <h3 class="h4">Reset Numbering</h3>
                    <p>Rebuild references for existing records in the selected type or all four types.</p>
                    <a class="btn btn-outline-secondary cn-series-action align-self-start" href="<?= self::e(AdminAccess::seriesUrl(['operation' => 'reset_numbering', 'type' => $type])) ?>">Reset Numbering</a>
                </div>
                <div class="cn-summary-tile">
                    <h3 class="h4">Start New Series</h3>
                    <p>Retire the current series and use a distinct prefix for a new period or convention.</p>
                    <a class="btn btn-outline-secondary cn-series-action align-self-start" href="<?= self::e(AdminAccess::seriesUrl(['operation' => 'start_new_series', 'type' => $type])) ?>">Start New Series</a>
                </div>
            </div>
        </section>
        <?php
    }


    private static function selector(string $selected, string $tab, array $configs, bool $showColumnLabels): void
    {
        ?>
        <nav class="card cn-selector" aria-label="<?= $tab === 'configuration' ? 'Configuration panels' : 'Record type' ?>">
            <div class="list-group list-group-flush">
                <?php foreach (self::TYPES as $key => [$label, $icon]) : ?>
                    <?php $active = !$showColumnLabels && $selected === $key; ?>
                    <a class="list-group-item list-group-item-action cn-select-item<?= $active ? ' cn-selected' : '' ?>"
                        <?= $active ? 'aria-current="page"' : '' ?>
                        href="<?= self::e(AdminAccess::url(['tab' => $tab, 'type' => $key])) ?>">
                        <span><i class="ti <?= self::e($icon) ?>" aria-hidden="true"></i><?= self::e($label) ?></span>
                        <?php if ($tab === 'configuration') {
                            self::enabledBadge($configs[$key] ?? null);
                        } ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if ($tab === 'configuration') : ?>
                <div class="cn-display-settings" role="group" aria-labelledby="cn-display-settings-heading">
                    <p id="cn-display-settings-heading" class="cn-selector-heading text-secondary mb-0">Display settings</p>
                    <a class="list-group-item list-group-item-action cn-select-item<?= $showColumnLabels ? ' cn-selected' : '' ?>"
                        <?= $showColumnLabels ? 'aria-current="page"' : '' ?>
                        href="<?= self::e(AdminAccess::url(['panel' => 'reference-columns', 'type' => $selected])) ?>">
                        <span><i class="ti ti-columns" aria-hidden="true"></i>Reference columns</span>
                    </a>
                </div>
            <?php endif; ?>
        </nav>
        <?php
    }

    private static function configuration(
        string $type,
        ?array $config,
        array $stats,
        array $draft,
        bool $canReadOperations,
        bool $canManageSeries
    ): void {
        [$label, $icon] = self::TYPES[$type];
        $available = $stats['status'] === 'available';
        $locked = $stats['locked'] ?? false;
        $exhausted = $stats['exhausted'] ?? false;
        $enabled = (bool) ($config['is_enabled'] ?? false);
        $values = $config ?? [];
        if (($draft['cn_action'] ?? null) === 'save') {
            if (!isset($draft['enabled']) || $draft['enabled'] === '1') {
                $enabled = isset($draft['enabled']);
            }
            if ($available && !$locked) {
                foreach (['prefix', 'digits', 'start_number', 'min_glpi_id', 'numbering_mode'] as $key) {
                    if (is_string($draft[$key] ?? null)) {
                        $values[$key] = $draft[$key];
                    }
                }
            }
        }
        ?>
        <section class="card" aria-labelledby="cn-config-heading">
            <form class="cn-settings" method="post" action="<?= self::e(AdminAccess::url(['type' => $type])) ?>"
                data-locked="<?= $locked ? '1' : '0' ?>" data-available="<?= $available ? '1' : '0' ?>"
                data-saved-start="<?= self::e($config['start_number'] ?? '') ?>"
                data-saved-next="<?= self::e($stats['next_number'] ?? '') ?>" data-max-id="<?= PHP_INT_MAX ?>">
                <input type="hidden" name="cn_action" value="save">
                <input type="hidden" name="record_type" value="<?= self::e($type) ?>">
                <div class="card-header cn-panel-heading">
                    <h2 id="cn-config-heading" class="h3 mb-0"><i class="ti <?= self::e($icon) ?>" aria-hidden="true"></i>
                        <?= self::e($label) ?> — Numbering Configuration</h2>
                    <div class="cn-status-group">
                        <?php if ($config !== null) {
                            self::badge('Configured', 'neutral');
                        }
                        self::enabledBadge($config); ?>
                        <?php if ($available) {
                            self::badge($locked ? 'Locked' : 'Editable', 'neutral');
                        } ?>
                        <?php if ($exhausted) {
                            self::badge('Exhausted', 'warning');
                        } ?>
                    </div>
                    <?php if ($available) : ?>
                        <label class="form-check form-switch cn-enable mb-0">
                            <input class="form-check-input" id="cn-<?= self::e($type) ?>-enabled" type="checkbox"
                                role="switch" name="enabled" value="1" <?= $enabled ? ' checked' : '' ?>>
                            <span class="form-check-label">Enable numbering</span>
                        </label>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (!$available) : ?>
                        <div class="alert alert-warning" role="status">Series data is unavailable. Configuration is read-only until the series can be verified.</div>
                    <?php elseif ($locked) : ?>
                        <div class="alert alert-info" role="status">
                            Series settings are locked. You can still change enablement.
                            <?php if ($canManageSeries) : ?>
                                <a class="alert-link" href="#cn-series-actions">Go to series actions</a>
                            <?php endif; ?>
                            <?php if ($canReadOperations) : ?>
                                <a class="alert-link" href="<?= self::e(AdminAccess::url(['tab' => 'operations', 'type' => $type])) ?>">View series in Operations</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="cn-config-grid cn-settings-grid">
                        <div class="cn-config-main">
                            <div class="cn-preview-grid">
                                <div class="cn-summary-tile">
                                    <h3 class="form-label cn-summary-heading">Current series</h3>
                                    <?php if ($available) : ?>
                                        <div class="cn-series-identity">
                                            <strong><?= self::e($stats['prefix'] === '' ? 'Numeric only' : $stats['prefix']) ?></strong>
                                            <span class="text-secondary">Started <?= self::e(Html::convDate($stats['created_at'])) ?></span>
                                        </div>
                                    <?php else : ?>
                                        <strong>Unavailable</strong>
                                    <?php endif; ?>
                                </div>
                                <div class="cn-summary-tile">
                                    <h3 class="form-label cn-summary-heading">Next reference (preview)</h3>
                                    <strong id="cn-saved-preview" class="cn-reference<?= isset($stats['next_reference']) ? ' cn-reference-saved' : '' ?>"><?= self::e(self::savedNext($stats, 'next_reference')) ?></strong>
                                    <?php if ($available && !$stats['enabled']) : ?>
                                        <span class="text-secondary">Numbering is disabled.</span>
                                    <?php elseif ($available && !$locked) : ?>
                                        <span class="text-secondary">Saved settings</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($available && !$locked) : ?>
                                    <?php [$preview, $invalid] = self::draftPreview($type, $values, $config, $stats); ?>
                                    <div class="cn-summary-tile" aria-live="polite" aria-atomic="true">
                                        <span class="form-label">Draft reference preview</span>
                                        <strong id="cn-draft-preview" class="cn-reference cn-reference-draft<?= $invalid !== '' ? ' cn-reference-invalid' : '' ?>"><?= self::e($preview) ?></strong>
                                        <span class="text-secondary" id="cn-draft-state"><?= $enabled ? 'Preview only' : 'Preview only · numbering disabled' ?></span>
                                        <span class="text-danger" id="cn-preview-warning" <?= $invalid === '' ? 'hidden' : '' ?>><?= self::e($invalid) ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php self::configurationFields($type, $values, !$available || $locked); ?>
                        </div>
                        <?php self::configurationHelp($values, !$available || $locked); ?>
                        <?php self::stats($stats); ?>
                    </div>
                </div>
                <?php if ($available) : ?>
                    <div class="card-footer"><button class="btn btn-primary" type="submit">Save settings</button></div>
                <?php endif; ?>
            </form>
        </section>
        <?php
    }

    private static function configurationFields(string $type, array $values, bool $locked): void
    {
        $mode = $values['numbering_mode'] ?? '';
        ?>
        <div class="cn-fields">
            <div class="cn-field cn-mode-field">
                <label class="form-label" for="cn-mode">Numbering mode<?php self::readOnlyLabel($locked); ?></label>
                <?php if ($locked) : ?>
                    <div class="cn-locked-control">
                        <input id="cn-mode" class="form-control form-control-sm" aria-describedby="cn-mode-help"
                            value="<?= self::e(self::MODES[$mode][0] ?? 'Unavailable') ?>" readonly>
                        <i class="ti ti-lock cn-lock" aria-hidden="true"></i>
                    </div>
                <?php else : ?>
                    <select id="cn-mode" class="form-select form-select-sm" name="numbering_mode" aria-describedby="cn-mode-help">
                        <?php if (!isset(self::MODES[$mode])) : ?><option value="">Choose a mode</option><?php endif; ?>
                        <?php foreach (self::MODES as $key => [$name, $help]) : ?>
                            <option value="<?= self::e($key) ?>" data-help="<?= self::e($help) ?>" <?= $mode === $key ? 'selected' : '' ?>><?= self::e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <div class="cn-field-column">
                <?php self::field('Custom prefix', 'cn-' . $type . '-prefix', 'prefix', $values['prefix'] ?? '', 32, $locked, 'Letters, numbers, periods, underscores, slashes and hyphens.'); ?>
                <?php self::field('Number width', 'cn-' . $type . '-digits', 'digits', $values['digits'] ?? '', 2,
                    $locked, descriptionId: $locked ? null : 'cn-width-help'); ?>
            </div>
            <div class="cn-field-column">
                <?php self::field('Initial sequence number', 'cn-' . $type . '-start', 'start_number', $values['start_number'] ?? '', 18, $locked, 'First custom reference number.'); ?>
                <?php self::field('Minimum native GLPI ID', 'cn-' . $type . '-minimum', 'min_glpi_id', $values['min_glpi_id'] ?? '', 19,
                    $locked, inactive: $mode !== StorageSchema::ADVANCED, descriptionId: $locked ? null : 'cn-minimum-help'); ?>
            </div>
        </div>
        <?php
    }

    private static function configurationHelp(array $values, bool $locked): void
    {
        $mode = $values['numbering_mode'] ?? '';
        ?>
        <div class="cn-config-help">
            <?php if (!$locked) : ?>
                <div class="cn-field-guidance form-text">
                    <div id="cn-width-help">Number width allows 1 to 18 digits.</div>
                    <div id="cn-minimum-help">The minimum native GLPI ID is an inclusive threshold for new records in Advanced mode.</div>
                </div>
            <?php endif; ?>
            <div class="cn-mode-info">
                <i class="ti ti-info-circle" aria-hidden="true"></i>
                <div id="cn-mode-help" aria-live="polite"><?= self::e(self::MODES[$mode][1] ?? ($locked ? 'Numbering mode is unavailable.' : 'Choose a mode to see its eligibility rules.')) ?></div>
            </div>
        </div>
        <?php
    }

    private static function field(string $label, string $id, string $name, mixed $value, int $length, bool $locked, string $help = '', bool $inactive = false, ?string $descriptionId = null): void
    {
        // The locked panel already explains the series policy and shows the saved values.
        $help = $locked ? '' : $help;
        $descriptionId ??= $help === '' ? null : $id . '-help';
        ?>
        <div class="cn-field">
            <label class="form-label" for="<?= self::e($id) ?>"><?= self::e($label) ?><?php self::readOnlyLabel($locked); ?></label>
            <div<?= $locked ? ' class="cn-locked-control"' : '' ?>>
                <input class="form-control form-control-sm" type="text" id="<?= self::e($id) ?>" maxlength="<?= $length ?>"
                    <?= in_array($name, ['digits', 'start_number', 'min_glpi_id'], true) ? 'inputmode="numeric"' : '' ?>
                    <?= $descriptionId === null ? '' : 'aria-describedby="' . self::e($descriptionId) . '"' ?>
                    <?= $locked ? '' : 'name="' . self::e($name) . '"' ?>
                    value="<?= self::e($value) ?>"<?= $locked || $inactive ? ' readonly' : '' ?>>
                <?php if ($locked) : ?><i class="ti ti-lock cn-lock" aria-hidden="true"></i><?php endif; ?>
            </div>
            <?php if ($help !== '') : ?><div class="form-text" id="<?= self::e($id . '-help') ?>"><?= self::e($help) ?></div><?php endif; ?>
        </div>
        <?php
    }

    private static function readOnlyLabel(bool $locked): void
    {
        if ($locked) {
            echo '<span class="visually-hidden"> (read only)</span>';
        }
    }

    private static function draftPreview(string $type, array $values, array $config, array $stats): array
    {
        try {
            if (!isset(self::MODES[$values['numbering_mode']])) {
                throw new \InvalidArgumentException('Select a numbering mode.');
            }
            $normalized = ConfigurationValidator::validate(
                $type, (string) $values['prefix'], (string) $values['digits'], (string) $values['start_number'], false,
                $values['numbering_mode'] === StorageSchema::ADVANCED ? (string) $values['min_glpi_id'] : '1'
            );
            $next = CounterPolicy::resolveNext($config, ['next_number' => $stats['next_number']], false,
                $normalized['start_number'], $normalized['digits']);
            return [ReferenceFormatter::format($normalized['prefix'], $next, $normalized['digits']), ''];
        } catch (\InvalidArgumentException | \RuntimeException $exception) {
            return ['Invalid draft', $exception->getMessage()];
        }
    }

    private static function stats(array $stats, bool $showAdditional = false): void
    {
        $fields = [
            'issued' => 'References issued', 'next_number' => 'Next sequence number',
            'total' => 'Total capacity', 'remaining' => 'Remaining',
        ];
        if ($showAdditional) {
            $fields += [
                'reserved' => 'Reserved', 'skipped' => 'Recorded skips',
                'unclassified_consumed' => 'Unclassified consumption',
            ];
        }
        ?>
        <aside class="cn-series-stats" aria-labelledby="cn-series-status">
            <h3 class="form-label cn-summary-heading" id="cn-series-status"><i class="ti ti-chart-bar" aria-hidden="true"></i>
                <?= $showAdditional ? 'Active series status' : 'Series status' ?></h3>
            <dl>
                <?php foreach ($fields as $key => $label) :
                    $value = $key === 'next_number' ? self::savedNext($stats, $key) : ($stats[$key] ?? 'Unavailable');
                    $chip = match (true) {
                        !ctype_digit($value) => '',
                        $key === 'remaining' => $value === '0' ? ' cn-stat-depleted' : ' cn-stat-remaining',
                        default => ' cn-stat-numeric',
                    };
                    ?>
                    <div><dt><?= self::e($label) ?></dt>
                        <dd><span class="cn-stat-value<?= $chip ?>"><?= self::e(self::formatCount($value)) ?></span></dd></div>
                <?php endforeach; ?>
            </dl>
        </aside>
        <?php
    }

    private static function formatCount(string $value): string
    {
        if (!ctype_digit($value)) {
            return $value;
        }
        // Read GLPI's grouping preference using a small value. Its formatter casts to float.
        $separator = substr(Html::formatNumber(1000, false, 0), 1, -3);
        return preg_replace('/\B(?=(?:[0-9]{3})+\z)/', $separator, $value);
    }

    private static function columnLabels(array $draft, string $type): void
    {
        ?>
        <section class="card" aria-labelledby="cn-labels">
            <form method="post" action="<?= self::e(AdminAccess::url(['panel' => 'reference-columns', 'type' => $type])) ?>">
                <input type="hidden" name="cn_action" value="save_label">
                <div class="card-header"><h2 class="h3 mb-0" id="cn-labels">Custom Reference Column Display</h2></div>
                <div class="card-body">
                    <p class="text-secondary">Set the labels used in GLPI lists when the plugin reference column is included. The Ticket label applies to incidents and requests.</p>
                    <div class="row g-3">
                        <?php foreach (self::LABELS as $name => $label) : ?>
                            <div class="col-12 col-lg-4">
                                <?php self::field($label . ' column name', 'cn-' . strtolower($label) . '-column-label', $name,
                                    ($draft['cn_action'] ?? null) === 'save_label' && is_string($draft[$name] ?? null)
                                        ? $draft[$name] : TicketColumnLabel::currentFor($label), 40, false); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="card-footer"><button class="btn btn-primary" type="submit">Save column names</button></div>
            </form>
        </section>
        <?php
    }

    private static function operations(string $type, array $stats, array $series, array $operations, bool $canRun): void
    {
        ?>
        <section class="card" aria-labelledby="cn-operations">
            <div class="card-header cn-panel-heading"><h2 class="h3 mb-0" id="cn-operations"><?= self::e(self::TYPES[$type][0]) ?> — Operations</h2></div>
            <div class="card-body">
                <p>Review active and retired series, current numbering capacity, and recorded historical job progress for the selected record type.</p>
                <div class="alert alert-info">
                    Use Configuration for numbering series changes. Historical Numbering assigns references to eligible unnumbered records.
                </div>
                <?php if ($canRun) : ?>
                    <a class="btn btn-primary cn-series-submit mb-3" href="<?= self::e(AdminAccess::seriesUrl([
                        'operation' => HistoricalNumbering::KIND, 'type' => $type,
                    ])) ?>">Preview Historical Numbering</a>
                <?php endif; ?>
                <div class="cn-config-grid">
                    <div>
                        <h3 class="h4">Series history</h3>
                        <?php if ($series === []) : ?><p>No series are recorded for this type.</p><?php else : ?>
                            <div class="table-responsive" tabindex="0" role="region" aria-label="Series history">
                                <table class="table table-vcenter">
                                    <thead><tr><th scope="col">Series</th><th scope="col">Prefix</th><th scope="col">Mode</th><th scope="col">Status</th><th scope="col">Retired on</th><th scope="col">Counter at retirement</th></tr></thead>
                                    <tbody><?php foreach ($series as $row) : ?>
                                        <tr><td>#<?= self::e($row['id']) ?></td><td><?= self::e($row['prefix'] === '' ? 'Numeric only' : $row['prefix']) ?></td>
                                            <td><?= self::e(self::MODES[$row['mode']][0] ?? 'Unavailable') ?></td>
                                            <td><?= $row['retired_at'] === null ? 'Active' : 'Retired' ?></td>
                                            <td><?= self::e($row['retired_at'] === null ? '—' : Html::convDate($row['retired_at'])) ?></td>
                                            <td><?= self::e($row['retired_next_number'] === null ? '—' : self::formatCount((string) $row['retired_next_number'])) ?></td></tr>
                                    <?php endforeach; ?></tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                        <h3 class="h4 mt-4">Historical operations</h3>
                        <?php if ($operations === []) : ?><p>No historical operations are recorded for this type.</p><?php else : ?>
                            <div class="table-responsive" tabindex="0" role="region" aria-label="Historical operations">
                                <table class="table table-vcenter">
                                    <thead><tr><th scope="col">Operation</th><th scope="col">Series</th><th scope="col">Status</th>
                                        <th scope="col">Candidates</th><th scope="col">Assigned</th><th scope="col">Skipped</th><th scope="col">Committed through</th><th scope="col">Details</th></tr></thead>
                                    <tbody><?php foreach ($operations as $row) : ?>
                                        <tr><?php foreach (['id', 'series_id', 'status', 'candidate_count', 'assigned', 'skipped', 'committed_ordinal'] as $field) : ?>
                                            <td><?= self::e($field === 'status' ? ucfirst($row[$field]) : $row[$field]) ?></td>
                                        <?php endforeach; ?>
                                            <td><?php self::historicalDetails($type, $row, $canRun); ?></td>
                                        </tr>
                                    <?php endforeach; ?></tbody>
                                </table>
                            </div>
                            <?php if (count($operations) === 50) : ?><p>Showing the latest 50 operations.</p><?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php self::stats($stats, showAdditional: true); ?>
                </div>
            </div>
        </section>
        <?php
    }

    private static function historicalDetails(string $type, array $row, bool $canRun): void
    {
        $count = (int) $row['candidate_count'];
        $processed = (int) $row['committed_ordinal'];
        $remaining = max(0, $count - (int) $row['assigned'] - (int) $row['skipped']);
        $range = '—';
        if ($row['reserved_from'] !== null && $row['digits'] !== null && (int) $row['reserved_count'] > 0) {
            $first = (int) $row['reserved_from'];
            $range = HistoricalNumbering::format($row, $first) . ' – '
                . HistoricalNumbering::format($row, $first + (int) $row['reserved_count'] - 1);
        }
        $status = $row['status'];
        $message = match ($row['failure_code']) {
            'numbering_disabled' => 'Numbering was disabled. Re-enable numbering and resume the operation.',
            'approval_revoked' => 'The approving administrator no longer has the required grant.',
            'manual_pause' => 'An administrator paused this operation.',
            'batch_rolled_back' => 'The last batch rolled back. Review the cause before resuming.',
            default => null,
        };
        ?>
        <details>
            <summary>Operation #<?= self::e($row['id']) ?></summary>
            <dl class="cn-audit-detail mb-2">
                <dt>Record type</dt><dd><?= self::e(self::TYPES[$type][0]) ?></dd>
                <dt>Reserved references</dt><dd><?= self::e($range) ?></dd>
                <dt>Processed</dt><dd><?= self::e($processed) ?> of <?= self::e($count) ?></dd>
                <dt>Remaining</dt><dd><?= self::e($remaining) ?></dd>
                <?php foreach (['confirmed_at' => 'Confirmed', 'date_mod' => 'Last activity'] as $field => $label) : ?>
                    <dt><?= self::e($label) ?></dt><dd><?= self::e($row[$field] === null ? '—' : Html::convDateTime($row[$field])) ?></dd>
                <?php endforeach; ?>
                <?php if ($message !== null) : ?><dt>Status information</dt><dd><?= self::e($message) ?></dd><?php endif; ?>
            </dl>
            <?php if ($count > 0) : ?>
                <progress class="w-100" aria-label="Historical numbering progress" value="<?= min($processed, $count) ?>" max="<?= $count ?>"></progress>
            <?php endif; ?>
            <?php if ($canRun && HistoricalWorker::isProductJob($row) && in_array($status, HistoricalWorker::MANAGED, true)) : ?>
                <form method="post" action="<?= self::e(AdminAccess::seriesUrl()) ?>" class="mt-2">
                    <input type="hidden" name="action" value="job_control">
                    <input type="hidden" name="record_type" value="<?= self::e($type) ?>">
                    <input type="hidden" name="job" value="<?= self::e($row['id']) ?>">
                    <?php if (in_array($status, ['pending', 'running'], true)) : ?>
                        <button class="btn btn-outline-secondary btn-sm" name="command" value="pause" formnovalidate>Pause</button>
                    <?php else : ?>
                        <button class="btn btn-outline-secondary btn-sm" name="command" value="resume" formnovalidate>Resume</button>
                    <?php endif; ?>
                    <label class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="acknowledge" value="1" required>
                        <span class="form-check-label">Keep unused numbers reserved when cancelling.</span>
                    </label>
                    <button class="btn btn-outline-secondary btn-sm" name="command" value="cancel">Cancel operation</button>
                </form>
            <?php endif; ?>
        </details>
        <?php
    }

    private static function audit(DBmysql $db, array $query): void
    {
        if (isset($query['reset_audit'])) {
            self::resetAudit($db, $query['reset_audit'], $query['after_mapping'] ?? '0');
            return;
        }
        // GLPI applies an eligible user's timezone to the PHP and database sessions.
        $zone = new DateTimeZone(date_default_timezone_get());
        $fields = [
            'from' => 'From date', 'through' => 'Through date', 'actor_id' => 'Administrator ID',
            'record_type' => 'Record type', 'action' => 'Action', 'outcome' => 'Outcome', 'operation_id' => 'Operation ID',
        ];
        $filters = array_intersect_key($query, $fields);
        $before = $query['before'] ?? null;
        $events = [];
        $error = null;
        try {
            if ($before !== null && !is_string($before)) {
                throw new \InvalidArgumentException('Invalid audit page cursor.');
            }
            $events = OperationJournal::auditPage($db, $before, $filters, 51, $zone);
        } catch (\InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        } catch (Throwable) {
            $error = 'Audit history could not be loaded. Try again.';
        }
        $hasNext = count($events) > 50;
        $events = array_slice($events, 0, 50);
        $filterApplied = array_filter($filters, static fn ($value) => $value !== '') !== [];
        ?>
        <section class="card" aria-labelledby="cn-audit-heading">
            <div class="card-header"><h2 class="h3 mb-0" id="cn-audit-heading">Audit Logs</h2></div>
            <div class="card-body">
                <p class="text-secondary" id="cn-audit-timezone">Timestamps and date filters use <?= self::e($zone->getName()) ?>. Both filter dates are inclusive.</p>
                <form class="cn-audit-filters" method="get" action="<?= self::e(AdminAccess::url()) ?>">
                    <input type="hidden" name="tab" value="audit">
                    <?php foreach ($fields as $name => $label) :
                        $options = match ($name) {
                            'record_type' => array_map(static fn ($type) => $type[0], self::TYPES),
                            'action' => AuditLog::ACTIONS,
                            'outcome' => ['success' => 'Success', 'rejected' => 'Rejected', 'denied' => 'Denied', 'failed' => 'Failed'],
                            default => null,
                        };
                        $value = is_string($filters[$name] ?? null) ? $filters[$name] : '';
                        ?>
                        <div>
                            <label class="form-label" for="cn-audit-<?= self::e($name) ?>"><?= self::e($label) ?></label>
                            <?php if ($options !== null) : ?>
                                <select class="form-select" id="cn-audit-<?= self::e($name) ?>" name="<?= self::e($name) ?>">
                                    <option value="">All</option>
                                    <?php foreach ($options as $key => $option) : ?>
                                        <option value="<?= self::e($key) ?>" <?= $value === $key ? 'selected' : '' ?>><?= self::e($option) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else : ?>
                                <input id="cn-audit-<?= self::e($name) ?>" class="form-control" name="<?= self::e($name) ?>"
                                    <?= in_array($name, ['from', 'through'], true) ? 'type="date" aria-describedby="cn-audit-timezone"' : 'type="text"' ?>
                                    value="<?= self::e($value) ?>">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="cn-audit-actions">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        <a class="btn btn-outline-secondary" href="<?= self::e(AdminAccess::url(['tab' => 'audit'])) ?>">Clear</a>
                    </div>
                    <p class="text-secondary mb-0" id="cn-audit-loading" role="status" hidden>Loading audit history…</p>
                </form>
                <?php if ($error !== null) : ?>
                    <div class="alert alert-warning mt-3" role="alert"><?= self::e($error) ?></div>
                <?php elseif ($events === []) : ?>
                    <p class="mt-3" role="status"><?= $filterApplied ? 'No audit entries match these filters.' :
                        ($before === null ? 'No audit entries have been recorded.' : 'There are no older audit entries.') ?></p>
                <?php else : ?>
                    <div class="table-responsive mt-3 cn-audit-table" tabindex="0" role="region" aria-label="Audit results">
                        <table class="table table-vcenter">
                            <thead><tr><th scope="col">Date and time</th><th scope="col">Administrator</th>
                                <th scope="col">Record type</th><th scope="col">Action</th><th scope="col">Outcome</th>
                                <th scope="col">Affected records</th><th scope="col">Operation ID</th><th scope="col">Details</th></tr></thead>
                            <tbody><?php foreach ($events as $event) :
                                $local = (new DateTimeImmutable($event['date_creation']))->setTimezone($zone);
                                ?>
                                <tr>
                                    <td><time datetime="<?= self::e($event['date_creation']) ?>"><?= self::e(Html::convDateTime($local->format('Y-m-d H:i:s'), with_seconds: true)) ?></time></td>
                                    <td><?= self::e($event['actor_name'] ?? 'Account unavailable') ?>
                                        <span class="text-secondary">#<?= self::e($event['actor_id']) ?></span></td>
                                    <td><?= self::e(self::TYPES[$event['record_type']][0] ?? $event['record_type'] ?? '—') ?></td>
                                    <td><?= self::e(AuditLog::ACTIONS[$event['action']] ?? $event['action']) ?></td>
                                    <td><?= self::e(ucfirst($event['outcome'])) ?></td>
                                    <td><?= self::e($event['affected_count'] ?? '—') ?></td>
                                    <td><?= self::e($event['operation_id'] ?? '—') ?></td>
                                    <td><details><summary>Event #<?= self::e($event['id']) ?></summary>
                                        <dl class="cn-audit-detail mb-0">
                                            <?php $resetResult = $event['action'] === 'reset_numbering' && $event['record_type'] !== null
                                                ? ($event['value_after'][$event['record_type']] ?? []) : []; ?>
                                            <?php if (isset($resetResult['excluded_reclassified'])) : ?>
                                                <dt>Excluded reclassified records</dt>
                                                <dd><?= self::e(self::formatCount((string) $resetResult['excluded_reclassified'])) ?>
                                                    <?= self::e($resetResult['exclusion_reason'] ?? '') ?></dd>
                                            <?php endif; ?>
                                            <?php foreach (['value_before' => 'Previous values', 'value_after' => 'New values', 'reason' => 'Reason', 'failure_code' => 'Result code'] as $key => $label) : ?>
                                                <dt><?= self::e($label) ?></dt>
                                                <dd><?= self::e(is_array($event[$key]) ? json_encode($event[$key], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : ($event[$key] ?? '—')) ?></dd>
                                            <?php endforeach; ?>
                                        </dl>
                                        <?php if ($event['action'] === 'reset_numbering' && $event['outcome'] === 'success'
                                            && is_array($event['value_after'])
                                            && array_intersect(array_keys($event['value_after']), StorageSchema::TYPES) !== []) : ?>
                                            <a href="<?= self::e(AdminAccess::url(['tab' => 'audit', 'reset_audit' => $event['id']])) ?>">Reference mappings</a>
                                        <?php endif; ?>
                                    </details></td>
                                </tr>
                            <?php endforeach; ?></tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <nav class="d-flex flex-wrap gap-2" aria-label="Audit pages">
                    <?php if ($before !== null && $error === null) : ?>
                        <a class="btn btn-outline-secondary" href="<?= self::e(AdminAccess::url(['tab' => 'audit'] + $filters)) ?>">Newest results</a>
                    <?php endif; ?>
                    <?php if ($hasNext) : ?>
                        <a class="btn btn-outline-secondary" href="<?= self::e(AdminAccess::url(['tab' => 'audit', 'before' => end($events)['id']] + $filters)) ?>">Older results</a>
                    <?php endif; ?>
                </nav>
            </div>
        </section>
        <?php
    }

    private static function resetAudit(DBmysql $db, mixed $event, mixed $after): void
    {
        $id = filter_var($event, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $cursor = filter_var($after, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($id === false || $cursor === false) {
            throw new \InvalidArgumentException('Invalid mapping page.');
        }
        $rows = iterator_to_array($db->request([
            'FROM' => StorageSchema::RESET_MAPPINGS,
            'WHERE' => ['audit_id' => $id, 'id' => ['>', $cursor]], 'ORDER' => ['id'], 'LIMIT' => 101,
        ]), false);
        $shown = array_slice($rows, 0, 100);
        ?>
        <section class="card" aria-labelledby="cn-reset-audit">
            <div class="card-header"><h2 class="h3 mb-0" id="cn-reset-audit">Reset Numbering reference mappings</h2></div>
            <div class="card-body">
                <p>Audit event #<?= self::e($id) ?></p>
                <?php if ($shown === []) : ?>
                    <p>No mappings on this page.</p>
                <?php else : ?>
                    <?php self::referenceMappings($shown); ?>
                <?php endif; ?>
                <a class="btn btn-outline-secondary" href="<?= self::e(AdminAccess::url(['tab' => 'audit'])) ?>">Return to Audit Logs</a>
                <?php if (count($rows) > 100) : ?>
                    <a class="btn btn-outline-secondary" href="<?= self::e(AdminAccess::url([
                        'tab' => 'audit', 'reset_audit' => $id, 'after_mapping' => end($shown)['id'],
                    ])) ?>">Next mappings</a>
                <?php endif; ?>
            </div>
        </section>
        <?php
    }

    private static function enabledBadge(?array $config): void
    {
        if ($config === null) {
            self::badge('Not configured', 'neutral');
            return;
        }
        self::badge((bool) $config['is_enabled'] ? 'Enabled' : 'Disabled', (bool) $config['is_enabled'] ? 'enabled' : 'neutral');
    }

    private static function badge(string $label, string $style): void
    {
        echo '<span class="badge cn-badge cn-badge-' . self::e($style) . '">' . self::e($label) . '</span>';
    }

    private static function savedNext(array $stats, string $field): string
    {
        return ($stats['exhausted'] ?? false) ? 'Exhausted' : ($stats[$field] ?? 'Unavailable');
    }

    private static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
