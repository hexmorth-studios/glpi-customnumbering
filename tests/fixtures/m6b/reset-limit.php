<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\BulkReset;
use GlpiPlugin\Customnumbering\ConfigurationStore;
use GlpiPlugin\Customnumbering\HistoricalNumbering;
use GlpiPlugin\Customnumbering\HistoricalWorker;
use GlpiPlugin\Customnumbering\OperationJournal;
use GlpiPlugin\Customnumbering\ReferenceAllocator;
use GlpiPlugin\Customnumbering\StorageSchema as S;

require __DIR__ . '/workload.php';

function fixtureTickets(int $count, int $type, bool $deleted = false): int
{
    global $DB;
    $before = scalar('SELECT COALESCE(MAX(id),0) FROM glpi_tickets');
    $flag = (int) $deleted;
    $DB->doQuery("INSERT INTO glpi_tickets (name,type,is_deleted)"
        . " SELECT 'M6B-R1 boundary ticket',$type,$flag FROM seq_1_to_$count");
    return scalar("SELECT MIN(id) FROM glpi_tickets WHERE id>$before");
}

function rejectOversized(Closure $operation): void
{
    try {
        $operation();
    } catch (InvalidArgumentException $exception) {
        if (str_contains($exception->getMessage(), '9,500-record limit')) {
            return;
        }
        throw $exception;
    }
    throw new RuntimeException('Oversized operation was accepted.');
}

fixtureLogin();
$launcher = getenv('GLPI_CUSTOMNUMBERING_M6B_PHP');
if (realpath($launcher ?: '') !== $fixture . '/php'
    || scalar('SELECT COUNT(*) FROM glpi_tickets') !== 0
    || scalar('SELECT COUNT(*) FROM ' . S::REFERENCES) !== 0) {
    throw new RuntimeException('Use a fresh disposable fixture for the reset boundary test.');
}
foreach (['incident', 'request'] as $type) {
    ConfigurationStore::save($DB, $type, "M6BR1-$type-", '7', '1', true, '1',
        'include_existing', (int) Session::getLoginUserID());
}
$selected = settings(['incident'], 'BOUNDARY');
$all = settings(S::TYPES, 'BOUNDARY-ALL');
$first = fixtureTickets(9499, Ticket::INCIDENT_TYPE);
ReferenceAllocator::allocate($DB, 'incident', Ticket::class, $first);
fixtureTickets(12000, Ticket::INCIDENT_TYPE, true);
$template = new TicketTemplate();
requireCheck((bool) $template->add(['name' => 'M6B-R1 synthetic template', 'entities_id' => 0]), 'Created a native template');
requireCheck(BulkReset::preview($DB, $selected, 1)['count'] === 9499
    && BulkReset::preview($DB, $all, 1)['count'] === 9499,
    'Both scopes accept 9,499 numbered and unnumbered eligible records in a larger native population');

$protected = fixtureTickets(1, Ticket::DEMAND_TYPE);
ReferenceAllocator::allocate($DB, 'request', Ticket::class, $protected);
$DB->update(Ticket::getTable(), ['type' => Ticket::INCIDENT_TYPE], ['id' => $protected]);
$selectedPlan = BulkReset::preview($DB, $selected, 1);
$allPlan = BulkReset::preview($DB, $all, 1);
requireCheck($selectedPlan['count'] === 9499 && $selectedPlan['stats']['incident']['excluded_reclassified'] === 1
    && $allPlan['count'] === 9500, 'Cross-type attribution excludes a selected mapping and counts toward all-type scope');

$tables = [Ticket::getTable(), TicketTemplate::getTable(), S::REFERENCES, S::SEQUENCES, S::CONFIGS,
    S::SERIES, S::RESET_MAPPINGS, S::OPERATIONS, S::CANDIDATES, S::AUDIT];
$request = fixtureTickets(1, Ticket::DEMAND_TYPE);
$before = snapshotChecksums($tables);
rejectOversized(static fn () => BulkReset::preview($DB, $all, 1));
rejectOversized(static fn () =>
    BulkReset::execute($DB, verifiedIntent('reset_numbering', 'incident', $allPlan['digest'], $all)));
requireCheck(snapshotChecksums($tables) === $before, 'Combined all-type count of 9,501 rejects preview and stale confirmation without writes');
$DB->update(Ticket::getTable(), ['is_deleted' => 1], ['id' => $request]);

$live = spawnLive($launcher);
try {
    $upper = HistoricalNumbering::upperId($DB, 'incident');
    runReset($all, 'reset-all', $live, false);
    $DB->doQuery("UPDATE glpi_tickets SET is_deleted=1 WHERE id>$upper");
    $stale = fixtureTickets(1, Ticket::DEMAND_TYPE);
    $selectedPlan = BulkReset::preview($DB, $selected, 1);
    requireCheck($selectedPlan['count'] === 9500, 'Selected Incident reset accepts exactly 9,500 eligible mappings');
    $DB->update(Ticket::getTable(), ['type' => Ticket::INCIDENT_TYPE], ['id' => $stale]);
    $before = snapshotChecksums($tables);
    rejectOversized(static fn () => BulkReset::preview($DB, $selected, 96));
    rejectOversized(static fn () =>
        BulkReset::execute($DB, verifiedIntent('reset_numbering', 'incident', $selectedPlan['digest'], $selected)));
    requireCheck(snapshotChecksums($tables) === $before,
        'Reclassification after preview reaches 9,501 and rejects selected pagination and execution without writes');
    $DB->update(Ticket::getTable(), ['is_deleted' => 1], ['id' => $stale]);
    runReset($selected, 'reset-selected', $live, false);
} finally {
    closeLive($live);
}

fixtureTickets(9501, Ticket::INCIDENT_TYPE);
$history = HistoricalNumbering::preview($DB, 'incident', null);
requireCheck($history['count'] === 9501 && $history['error'] === null, 'Historical preview accepts 9,501 candidates');
$job = reserve($history);
requireCheck((int) OperationJournal::operation($DB, $job)['candidate_count'] === 9501
    && HistoricalWorker::runOneBatch($DB) === 100, 'Historical reservation persists 9,501 candidates and processes a full batch');
HistoricalWorker::control($DB, $job, 'incident', 'cancel');
createHttpUser();
report('completed', S::VERSION);
