<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\BulkReset;
use GlpiPlugin\Customnumbering\ConfigurationStore;
use GlpiPlugin\Customnumbering\HistoricalNumbering;
use GlpiPlugin\Customnumbering\HistoricalWorker;
use GlpiPlugin\Customnumbering\ReferenceAllocator;
use GlpiPlugin\Customnumbering\SeriesIntent;
use GlpiPlugin\Customnumbering\StorageSchema as Storage;

$root = getenv('GLPI_CUSTOMNUMBERING_M6A_ROOT');
if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M6AR1') !== 'ALLOW_FRESH_SOCKET_FIXTURE'
    || !$root || !is_file($root . '/vendor/autoload.php')) {
    throw new RuntimeException('Use a fresh disposable GLPI installation with a private MariaDB socket.');
}
require $root . '/vendor/autoload.php';
(new \Glpi\Kernel\Kernel())->boot();
[$database, $socketOnly] = $DB->doQuery('SELECT DATABASE(), @@skip_networking')->fetch_row();
if ($database !== 'cn_m6a_fresh' || (int) $socketOnly !== 1 || $DB->dbhost !== 'localhost'
    || !Plugin::isPluginActive('customnumbering') || !Storage::isReady($DB)
    || $DB->request(['FROM' => Ticket::getTable(), 'LIMIT' => 1])->current() !== null
    || $DB->request(['FROM' => Storage::REFERENCES, 'LIMIT' => 1])->current() !== null
    || $DB->request(['FROM' => Storage::OPERATIONS, 'LIMIT' => 1])->current() !== null) {
    throw new RuntimeException('Unexpected M6-A-R1 fixture database.');
}

$profile = $DB->request(['SELECT' => ['users_id', 'profiles_id'], 'FROM' => Profile_User::getTable(),
    'WHERE' => ['entities_id' => 0, 'is_recursive' => 1, 'users_id' => $DB->request([
        'SELECT' => ['id'], 'FROM' => User::getTable(), 'WHERE' => ['name' => 'glpi'],
    ])->current()['id']]])->current();
session_start();
$_SESSION['glpiID'] = (int) $profile['users_id'];
$_SESSION['glpiauthtype'] = Auth::DB_GLPI;
$_SESSION['glpiactiveprofile'] = ['id' => (int) $profile['profiles_id'], 'interface' => 'central',
    ...ProfileRight::getProfileRights((int) $profile['profiles_id'])];
$_SESSION['glpi_activeentities'] = [0];
$_SESSION['glpiactive_entity'] = 0;
$_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s');

function check(bool $passed, string $message): void
{
    if (!$passed) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

function reject(callable $action, string $error): void
{
    try {
        $action();
    } catch (InvalidArgumentException $exception) {
        check(str_contains($exception->getMessage(), $error), $error);
        return;
    }
    throw new RuntimeException("Expected rejection: $error");
}

function intent(string $action, string $type, string $digest, array $proposal): array
{
    // This database test starts at the verified-receipt boundary. HTTP fixtures cover the native password step.
    $intent = SeriesIntent::prepare(SeriesIntent::binding($action, $type, $digest), $proposal, 'Synthetic M6-A-R1');
    $intent['state'] = 'verified';
    return $intent;
}

function proposal(string $type, string $prefix): array
{
    return BulkReset::proposals([$type], [
        $type => ['prefix' => $prefix, 'digits' => '6', 'start_number' => '1'],
    ]);
}

$rows = static fn (string $table, array $where = []): array => iterator_to_array($DB->request([
    'FROM' => $table, 'WHERE' => $where, 'ORDER' => ['id'],
]), false);
$reference = static fn (int $id): array => $rows(Storage::REFERENCES, ['itemtype' => Ticket::class, 'items_id' => $id])[0];
$counter = static fn (string $type): int => (int) $rows(Storage::SEQUENCES, ['record_type' => $type])[0]['next_number'];
$add = static function (string $class, array $fields = []) use ($DB): int {
    $name = 'M6-A-R1 fixture ' . bin2hex(random_bytes(8));
    if (!$DB->insert($class::getTable(), ['name' => $name, 'entities_id' => 0] + $fields)) {
        throw new RuntimeException('Could not create a fixture record.');
    }
    return (int) $DB->request(['SELECT' => ['id'], 'FROM' => $class::getTable(), 'WHERE' => ['name' => $name]])->current()['id'];
};
$classification = ['incident' => Ticket::INCIDENT_TYPE, 'request' => Ticket::DEMAND_TYPE];
$reclassify = static function (int $id, string $type) use ($classification): void {
    $ticket = new Ticket();
    if (!$ticket->getFromDB($id) || !$ticket->update(['id' => $id, 'type' => $classification[$type]])
        || !$ticket->getFromDB($id) || (int) $ticket->fields['type'] !== $classification[$type]) {
        throw new RuntimeException('Native GLPI reclassification failed.');
    }
};
$snapshot = static function () use ($rows): array {
    return array_map($rows, [Storage::CONFIGS, Storage::SEQUENCES, Storage::SERIES, Storage::REFERENCES,
        Storage::OPERATIONS, Storage::CANDIDATES, Storage::RESET_MAPPINGS, Storage::AUDIT,
        Ticket::getTable(), Change::getTable(), Problem::getTable()]);
};
$native = static fn (): array => array_map($rows, [Ticket::getTable(), Change::getTable(), Problem::getTable()]);
$reservations = static fn (): array => array_map($rows, [Storage::OPERATIONS, Storage::CANDIDATES]);
$reserve = static function (string $type, int $upper) use ($DB, $rows): string {
    $plan = HistoricalNumbering::preview($DB, $type, $upper);
    if ($plan['error'] !== null || $plan['count'] !== 1 || $plan['excluded']['already_numbered'] < 1) {
        throw new RuntimeException('Historical Numbering should select only the single unnumbered fixture ticket.');
    }
    HistoricalNumbering::reserve($DB, intent(HistoricalNumbering::KIND, $type, $plan['digest'], ['upper' => $upper]));
    return (string) $rows(Storage::OPERATIONS, ['active_record_type' => $type])[0]['id'];
};

foreach (['incident' => 'R1-I-', 'request' => 'R1-R-'] as $type => $prefix) {
    ConfigurationStore::save($DB, $type, $prefix, '6', '1', true, '1', 'include_existing', (int) $profile['users_id']);
    $issued[$type] = $add(Ticket::class, ['type' => $classification[$type]]);
    ReferenceAllocator::allocate($DB, $type, Ticket::class, $issued[$type]);
    $original[$type] = $reference($issued[$type]);
}
foreach (['incident' => 'request', 'request' => 'incident'] as $origin => $target) {
    $reclassify($issued[$origin], $target);
    check($reference($issued[$origin]) === $original[$origin], "$origin to $target preserves the entire issued reference");
    $next = $counter($target);
    check(ReferenceAllocator::allocate($DB, $target, Ticket::class, $issued[$origin]) === $original[$origin]['reference']
        && $counter($target) === $next, "Retry allocation preserves the original attribution and the $target counter");
}
$eligible = [
    'incident' => $add(Ticket::class, ['type' => Ticket::INCIDENT_TYPE]),
    'request' => $add(Ticket::class, ['type' => Ticket::DEMAND_TYPE]),
];
$add(Change::class);
$add(Problem::class);
$all = proposal('incident', 'R1-ALL-I-') + proposal('request', 'R1-ALL-R-')
    + proposal('change', 'R1-ALL-C-') + proposal('problem', 'R1-ALL-P-');
$unblocked = BulkReset::preview($DB, $all, 1);
check($unblocked['count'] === 6, 'The all-type preview includes both cross-type references');
$pendingIntent = intent('reset_numbering', 'incident', $unblocked['digest'], $all);

foreach (['incident' => 'request', 'request' => 'incident'] as $origin => $target) {
    if ($origin === 'request') {
        $eligible[$origin] = $add(Ticket::class, ['type' => Ticket::DEMAND_TYPE]);
    }
    $job = $reserve($origin, $eligible[$origin]);
    check((int) $rows(Storage::CANDIDATES, ['operation_id' => $job])[0]['items_id'] === $eligible[$origin],
        "Historical Numbering in $origin excludes the opposite attribution from the reserved cohort");
    $before = $snapshot();
    reject(static fn () => BulkReset::preview($DB, $all, 1), ucfirst($origin) . ' has an outstanding');
    if ($origin === 'incident') {
        reject(static fn () => BulkReset::execute($DB, $pendingIntent), 'Incident has an outstanding');
    }
    reject(static fn () => BulkReset::preview($DB, proposal($origin, 'R1-BLOCK-'), 1), ucfirst($origin) . ' has an outstanding');
    $protectedPrefix = $origin === 'incident' ? 'R1-I-' : 'R1-R-';
    reject(static fn () => BulkReset::preview($DB, proposal($target, $protectedPrefix), 1), 'outside the reset scope');
    check($snapshot() === $before, 'Blocked resets preserve all numbering and native state');

    $settings = proposal($target, $target === 'incident' ? 'R1-SEL-I-' : 'R1-SEL-R-');
    $plan = BulkReset::preview($DB, $settings, 1);
    $stats = $plan['stats'][$target];
    check($plan['count'] === 1 && $stats['excluded_reclassified'] === 1 && $stats['next'] === 2
        && (int) $plan['mappings'][0]['items_id'] === $eligible[$target]
        && $plan['mappings'][0]['new_sequence_number'] === 1 && $snapshot() === $before,
        "Selected $target preview leaves the reclassified record out of capacity, numbering and mappings");
    $tight = BulkReset::preview($DB, BulkReset::proposals([$target], [
        $target => ['prefix' => 'R1-TIGHT-', 'digits' => '1', 'start_number' => '8'],
    ]), 1);
    check($tight['stats'][$target]['remaining'] === 1 && $tight['stats'][$target]['next_reference'] === 'R1-TIGHT-9',
        "Selected $target capacity fits the one included record and the next live number");

    $protected = [$native(), $reservations(), $counter($origin)];
    BulkReset::execute($DB, intent('reset_numbering', $target, $plan['digest'], $settings));
    check($reference($issued[$origin]) === $original[$origin] && $counter($target) === 2
        && [$native(), $reservations(), $counter($origin)] === $protected,
        "Selected $target reset preserves the original reference, native rows and outstanding $origin reservation");
    $audits = $rows(Storage::AUDIT, ['action' => 'reset_numbering']);
    $audit = end($audits);
    $result = json_decode($audit['value_after'], true, flags: JSON_THROW_ON_ERROR)[$target];
    check($audit['record_type'] === $target && (int) $audit['affected_count'] === 1
        && $result['excluded_reclassified'] === 1 && $result['exclusion_reason'] === BulkReset::RECLASSIFIED_EXCLUSION_REASON
        && count($rows(Storage::RESET_MAPPINGS, ['audit_id' => $audit['id']])) === 1,
        "Selected $target audit retains the count and reason with exactly one replacement mapping");
    HistoricalWorker::control($DB, $job, $origin, 'cancel');
}

$settings = proposal('request', 'R1-STALE-');
$plan = BulkReset::preview($DB, $settings, 1);
$reclassify($issued['incident'], 'incident');
$changed = $snapshot();
reject(static fn () => BulkReset::execute($DB, intent('reset_numbering', 'request', $plan['digest'], $settings)),
    'Records or numbering changed after review');
check($snapshot() === $changed, 'A classification change after preview leaves all state untouched by the rejected reset');
$reclassify($issued['incident'], 'request');

$plan = BulkReset::preview($DB, $settings, 1);
$DB->update(Storage::REFERENCES, ['series_id' => null], ['id' => $original['incident']['id']]);
$changed = $snapshot();
reject(static fn () => BulkReset::execute($DB, intent('reset_numbering', 'request', $plan['digest'], $settings)),
    'Records or numbering changed after review');
check($snapshot() === $changed, 'An excluded reference attribution change is detected even with identical counts and mappings');
$DB->update(Storage::REFERENCES, ['series_id' => $original['incident']['series_id']], ['id' => $original['incident']['id']]);

reject(static fn () => BulkReset::preview($DB, array_replace($all, proposal('incident', 'R1-I-')), 1),
    'protected series or reservation');
$plan = BulkReset::preview($DB, $all, 1);
check($plan['count'] === 7 && array_sum(array_column($plan['stats'], 'excluded_reclassified')) === 0,
    'A fresh unblocked all-type review includes every eligible native record');
$protected = [$native(), $reservations()];
BulkReset::execute($DB, intent('reset_numbering', 'incident', $plan['digest'], $all));
$audits = $rows(Storage::AUDIT, ['action' => 'reset_numbering']);
$audit = end($audits);
$mappings = $rows(Storage::RESET_MAPPINGS, ['audit_id' => $audit['id']]);
foreach (['incident' => 'request', 'request' => 'incident'] as $origin => $target) {
    $after = $reference($issued[$origin]);
    $matching = array_values(array_filter($mappings, static fn (array $row): bool =>
        (int) $row['items_id'] === $issued[$origin] && $row['itemtype'] === Ticket::class));
    check(count($matching) === 1 && $matching[0]['old_record_type'] === $origin && $matching[0]['record_type'] === $target
        && $matching[0]['old_series_id'] === $original[$origin]['series_id'] && $matching[0]['new_series_id'] === $after['series_id']
        && $after['record_type'] === $target && $after['id'] === $original[$origin]['id']
        && $after['date_creation'] === $original[$origin]['date_creation'],
        "Confirmed all-type reset maps the $origin reference into its current $target series and preserves identity");
}
check([$native(), $reservations()] === $protected && $audit['record_type'] === null
    && (int) $audit['affected_count'] === count($mappings) && count($mappings) === 7
    && $counter('incident') === 3 && $counter('request') === 4 && $counter('change') === 2 && $counter('problem') === 2,
    'All-type reset preserves native rows and reservations and records the complete cohort and counters');
