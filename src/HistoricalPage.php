<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

final class HistoricalPage
{
    public static function render(string $type, ?array $plan, ?array $intent, string $reason, ?string $error, bool $supported): void
    {
        $target = AdminAccess::seriesUrl();
        $back = AdminAccess::url(['tab' => 'operations', 'type' => $type]);
        $label = AdminPage::TYPES[$type][0];
        ?>
        <main class="container-fluid cn-admin" id="cn-admin">
            <section class="card" aria-labelledby="cn-historical">
                <div class="card-header"><h1 class="h2 mb-0" id="cn-historical">Historical Numbering — <?= htmlescape($label) ?></h1></div>
                <div class="card-body">
                    <p>Assign references to eligible unnumbered records in native GLPI ID order. Existing references stay assigned to their records.</p>
                    <?php if ($error !== null) : ?><div class="alert alert-danger" role="alert"><?= htmlescape($error) ?></div><?php endif; ?>
                    <?php if (!$supported) : ?>
                        <div class="alert alert-warning" role="status">GLPI native password confirmation is unavailable for this session.</div>
                    <?php endif; ?>
                    <?php if ($plan !== null) : ?>
                        <?php if ($intent === null) : ?>
                            <form class="mb-3" method="get" action="<?= htmlescape($target) ?>">
                                <input type="hidden" name="operation" value="historical_numbering">
                                <input type="hidden" name="type" value="<?= htmlescape($type) ?>">
                                <label class="form-label" for="cn-historical-cutoff">Upper native GLPI ID</label>
                                <div class="d-flex flex-wrap gap-2">
                                    <input class="form-control w-auto" id="cn-historical-cutoff" name="upper" type="number"
                                        min="1" value="<?= $plan['upper'] ?>" required>
                                    <button class="btn btn-outline-secondary" type="submit">Update preview</button>
                                </div>
                            </form>
                        <?php endif; ?>
                        <div class="cn-series-comparison mb-3">
                            <section class="cn-summary-tile">
                                <h2 class="h4">Selection</h2>
                                <dl class="cn-series-definition mb-0">
                                    <?php self::details([
                                        'Active series' => '#' . $plan['current']['active_series_id'],
                                        'Prefix' => $plan['current']['prefix'] ?: 'Numeric only',
                                        'Upper native GLPI ID' => $plan['upper'],
                                        'Minimum eligible native GLPI ID' => $plan['minimum'],
                                        'Eligible unnumbered records' => $plan['count'],
                                        'Already numbered excluded' => $plan['excluded']['already_numbered'],
                                        'Deleted excluded' => $plan['excluded']['deleted'],
                                        'Templates excluded' => $plan['excluded']['template'],
                                        'Below minimum excluded' => $plan['excluded']['below_minimum'],
                                    ]); ?>
                                </dl>
                            </section>
                            <section class="cn-summary-tile cn-proposed-series">
                                <h2 class="h4">Proposed reservation</h2>
                                <dl class="cn-series-definition mb-0">
                                    <?php self::details([
                                        'First proposed reference' => $plan['first'],
                                        'Last proposed reference' => $plan['last'],
                                        'Remaining capacity after reservation' => $plan['first'] === null ? null : $plan['remaining'],
                                        'Next live reference after reservation' => $plan['next_reference'],
                                    ]); ?>
                                </dl>
                            </section>
                        </div>
                        <?php if ($plan['error'] !== null) : ?>
                            <div class="alert alert-warning" role="status"><?= htmlescape($plan['error']) ?></div>
                        <?php endif; ?>
                        <?php if ($plan['legacy']) : ?>
                            <p>Confirmation consumes the one-off allowance for this migrated series.</p>
                        <?php endif; ?>
                        <p>Reviewing this preview leaves references and counters unchanged.</p>
                        <?php if ($supported && $plan['error'] === null) : ?>
                            <form method="post" action="<?= htmlescape($target) ?>">
                                <?php if ($intent === null) : ?>
                                    <input type="hidden" name="operation" value="historical_numbering">
                                    <input type="hidden" name="record_type" value="<?= htmlescape($type) ?>">
                                    <input type="hidden" name="upper" value="<?= $plan['upper'] ?>">
                                    <input type="hidden" name="digest" value="<?= htmlescape($plan['digest']) ?>">
                                    <label class="form-label" for="cn-historical-reason">Reason</label>
                                    <textarea class="form-control" id="cn-historical-reason" name="reason" maxlength="240" required><?= htmlescape($reason) ?></textarea>
                                    <div class="d-flex flex-wrap gap-2 mt-3"><button class="btn btn-primary cn-series-submit" type="submit" name="action" value="prepare">Review confirmation</button></div>
                                <?php else : ?>
                                    <p class="text-break"><strong>Reason</strong> <?= htmlescape($reason) ?></p>
                                    <input type="hidden" name="intent" value="<?= htmlescape($intent['id']) ?>">
                                    <label class="form-check">
                                        <input class="form-check-input" type="checkbox" name="acknowledge" value="1" required>
                                        <span class="form-check-label">I confirm this reservation. Skipped or cancelled numbers will remain unused.</span>
                                    </label>
                                    <div class="d-flex flex-wrap gap-2 mt-3">
                                        <button class="btn btn-primary cn-series-submit" type="submit" name="action" value="confirm">Verify with GLPI</button>
                                        <button class="btn btn-outline-secondary" type="submit" name="action" value="cancel" formnovalidate>Cancel</button>
                                    </div>
                                <?php endif; ?>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($intent === null) : ?>
                        <div class="d-flex flex-wrap mt-3"><a class="btn btn-outline-secondary" href="<?= htmlescape($back) ?>">Return to Operations</a></div>
                    <?php endif; ?>
                </div>
            </section>
        </main>
        <?php
    }

    private static function details(array $values): void
    {
        foreach ($values as $label => $value) {
            echo '<dt>' . htmlescape($label) . '</dt><dd>' . htmlescape((string) ($value ?? '—')) . '</dd>';
        }
    }
}
