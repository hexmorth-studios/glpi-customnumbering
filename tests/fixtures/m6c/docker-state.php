<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\BulkReset;
use GlpiPlugin\Customnumbering\ConfigurationStore;
use GlpiPlugin\Customnumbering\HistoricalWorker;
use GlpiPlugin\Customnumbering\NativeNumberingRecords;
use GlpiPlugin\Customnumbering\SeriesOperation;
use GlpiPlugin\Customnumbering\StorageSchema as S;

if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M6C_DOCKER') !== 'ALLOW_GITHUB_DISPOSABLE') {
    exit(1);
}
require '/var/www/glpi/vendor/autoload.php';
(new \Glpi\Kernel\Kernel())->boot();

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function row(string $table, array $where): ?array
{
    global $DB;
    return $DB->request(['FROM' => $table, 'WHERE' => $where, 'LIMIT' => 1])->current();
}

check(GLPI_VERSION === '12.0.3'
    && $DB->doQuery('SELECT DATABASE()')->fetch_row()[0] === 'cn_m6c_github'
    && in_array($DB->dbhost, ['db', 'db:3306'], true)
    && str_contains($DB->doQuery('SELECT VERSION()')->fetch_row()[0], '11.8.10-MariaDB'),
    'Unexpected Docker database or GLPI version.');

$action = $argv[1] ?? '';
$active = Plugin::isPluginActive('customnumbering');
check($active === ($action !== 'native'), 'Unexpected plugin state.');
if ($active) {
    check((new Plugin())->checkVersions('customnumbering') && PLUGIN_CUSTOMNUMBERING_VERSION === '0.9.0-alpha.2'
        && S::VERSION === 2 && S::isReady($DB), 'Plugin activation, version or schema readiness failed.');
}

if ($action === 'seed') {
    check(row(S::REFERENCES, []) === null && row(User::getTable(), ['name' => 'cnm3-admin']) === null, 'Fixture must be fresh.');
    $passwords = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    foreach (['admin' => 'Super-Admin', 'observer' => 'Observer'] as $role => $profileName) {
        $profile = row(Profile::getTable(), ['name' => $profileName]);
        check($profile !== null && preg_match('/^[a-f0-9]{48}$/D', $passwords[$role]) === 1, 'Invalid fixture profile or password.');
        $user = new User();
        $id = (int) $user->add([
            'name' => "cnm3-$role", 'password' => $passwords[$role], 'password2' => $passwords[$role],
            'is_active' => 1, 'profiles_id' => $profile['id'], 'entities_id' => 0, 'is_recursive' => 1, 'authtype' => Auth::DB_GLPI,
        ]);
        check($id > 0, 'Synthetic account creation failed.');
        $assignment = ['users_id' => $id, 'profiles_id' => $profile['id'], 'entities_id' => 0, 'is_recursive' => 1];
        check(row(Profile_User::getTable(), $assignment) !== null || (bool) (new Profile_User())->add($assignment), 'Fixture profile grant failed.');
    }
    check($DB->update(User::getTable(), ['is_active' => 0], ['name' => ['glpi', 'post-only', 'tech', 'normal']]), 'Unable to disable default fixture users.');

    $actor = row(User::getTable(), ['name' => 'cnm3-admin']);
    $_SESSION['glpiID'] = (int) $actor['id'];
    $_SESSION['glpiactiveprofile'] = ['id' => $actor['profiles_id'], 'interface' => 'central', ...ProfileRight::getProfileRights((int) $actor['profiles_id'])];
    $_SESSION['glpi_activeentities'] = [0];
    $_SESSION['glpiactive_entity'] = 0;
    $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s');
    foreach (S::TYPES as $type) {
        [$class, $nativeType] = NativeNumberingRecords::nativeType($type);
        ConfigurationStore::save($DB, $type, "R4-$type-", '6', '1', true, '1', 'include_existing', (int) $actor['id']);
        $count = $class === Ticket::class ? 8 : 1;
        for ($i = 1; $i <= $count; ++$i) {
            $name = "CN-M4-001 Sort fixture $type $i";
            $id = (int) (new $class())->add(['name' => $name, 'content' => 'Synthetic compatibility fixture', 'entities_id' => 0]
                + ($nativeType === null ? [] : ['type' => $nativeType]));
            check($id > 0 && row(S::REFERENCES, ['itemtype' => $class, 'items_id' => $id])['reference'] === sprintf('R4-%s-%06d', $type, $i),
                'Native creation did not allocate the expected type and sequence.');
        }
    }

    $before = SeriesOperation::current($DB, 'incident');
    try {
        ConfigurationStore::save($DB, 'incident', 'R4-locked-', '6', '1', true, '1', 'include_existing', (int) $actor['id']);
        throw new LogicException('Issued settings were incorrectly editable.');
    } catch (InvalidArgumentException) {
        check(SeriesOperation::current($DB, 'incident') === $before, 'Locked series changed.');
    }
    // Seed a record predating live allocation. The historical worker must issue its first reference.
    check($DB->insert(Change::getTable(), ['name' => 'R4 historic Change', 'entities_id' => 0]), 'Historical seed failed.');
    $task = row(CronTask::getTable(), ['itemtype' => HistoricalWorker::class, 'name' => HistoricalWorker::ACTION]);
    check((int) ($task['mode'] ?? -1) === CronTask::MODE_EXTERNAL && (int) $task['frequency'] === 60, 'Native automatic action differs from expected CLI registration.');
    echo 'PASS: Official GLPI activation, schema 2, native allocation of all four types, configuration lock and CLI action', PHP_EOL;
    exit;
}

if (in_array($action, ['light', 'dark', 'native'], true)) {
    $user = row(User::getTable(), ['name' => 'cnm3-admin']);
    $columns = $action === 'native' ? ['Ticket' => [2, 1, 12, 15]] : [
        'Ticket' => [2, 1, 950001, 12], 'Change' => [2, 1, 950001], 'Problem' => [2, 1, 950001],
    ];
    foreach ($columns as $itemtype => $options) {
        $scope = ['users_id' => $user['id'], 'itemtype' => $itemtype, 'interface' => 'central'];
        check($DB->delete(DisplayPreference::getTable(), $scope), 'Could not reset synthetic search columns.');
        foreach ($options as $rank => $num) {
            check($DB->insert(DisplayPreference::getTable(), $scope + ['rank' => $rank + 1, 'num' => $num]), 'Could not load fixture search columns.');
        }
    }
    check($DB->update(User::getTable(), ['palette' => $action === 'dark' ? 'auror_dark' : 'auror', 'list_limit' => 10],
        ['id' => $user['id']]), 'Could not set fixture display preferences.');
    exit;
}

if ($action === 'boundary') {
    $proposal = ['incident' => ['prefix' => 'R4-limit-incident-', 'digits' => '6', 'start_number' => '1']];
    $selected = BulkReset::proposals(['incident'], $proposal);
    foreach (['request', 'change', 'problem'] as $type) {
        $proposal[$type] = ['prefix' => "R4-limit-$type-", 'digits' => '6', 'start_number' => '1'];
    }
    $combined = BulkReset::proposals(S::TYPES, $proposal);
    $selectedBefore = BulkReset::preview($DB, $selected, 1)['count'];
    $combinedBefore = BulkReset::preview($DB, $combined, 1)['count'];
    check($selectedBefore === 8 && $combinedBefore === 19, 'Unexpected synthetic reset cohorts.');
    $fill = static function (int $count) use ($DB): void {
        $DB->doQuery("INSERT INTO glpi_tickets (name,type) SELECT 'R4 boundary',1 FROM seq_1_to_$count");
    };
    $fill(9500 - $combinedBefore);
    check(BulkReset::preview($DB, $combined, 1)['count'] === 9500, '9,500 combined candidates were rejected.');
    $fill(1);
    try {
        BulkReset::preview($DB, $combined, 1);
        throw new LogicException('A combined preview admitted 9,501 candidates.');
    } catch (InvalidArgumentException $error) {
        check(str_contains($error->getMessage(), '9,500-record limit'), 'Unexpected combined preview error.');
    }
    $fill($combinedBefore - $selectedBefore - 1);
    check(BulkReset::preview($DB, $selected, 1)['count'] === 9500, '9,500 selected candidates were rejected.');
    $fill(1);
    echo 'PASS: Reset planning accepts exactly 9,500 in both scopes and rejects 9,501 combined', PHP_EOL;
    exit;
}

if ($action === 'snapshot') {
    $tables = [S::CONFIGS, S::REFERENCES, S::SERIES, S::SEQUENCES, S::RESET_MAPPINGS, S::OPERATIONS, S::CANDIDATES,
        Ticket::getTable(), Change::getTable(), Problem::getTable()];
    $checksums = $DB->doQuery('CHECKSUM TABLE ' . implode(', ', $tables) . ' EXTENDED')->fetch_all(MYSQLI_ASSOC);
    check(count($checksums) === count($tables) && !in_array(null, array_column($checksums, 'Checksum'), true), 'Incomplete fixture snapshot.');
    echo hash('sha256', json_encode($checksums, JSON_THROW_ON_ERROR)), PHP_EOL;
    exit;
}

check($action === 'integrity', 'Unknown compatibility fixture operation.');
$historic = row(Change::getTable(), ['name' => 'R4 historic Change']);
$job = row(S::OPERATIONS, ['record_type' => 'change', 'status' => 'completed']);
check($historic !== null && $job !== null && (int) $job['committed_ordinal'] === 1
    && row(S::REFERENCES, ['itemtype' => Change::class, 'items_id' => $historic['id']])['reference'] === 'R4-change-000002',
    'Unattended CLI action did not assign the reserved reference.');
foreach (['reset_numbering' => 'problem', 'start_new_series' => 'request', 'historical_batch' => 'change'] as $event => $type) {
    check(row(S::AUDIT, ['action' => $event, 'record_type' => $type, 'outcome' => 'success']) !== null, 'Expected successful audit event missing.');
}
check(SeriesOperation::current($DB, 'request')['prefix'] === 'R4-next-request-', 'Start New Series was not applied.');
foreach (S::TYPES as $type) {
    [$class, $nativeType] = NativeNumberingRecords::nativeType($type);
    $native = row($class::getTable(), ['name' => "CN-M4-001 Sort fixture $type 1"]);
    $ref = row(S::REFERENCES, ['itemtype' => $class, 'items_id' => $native['id']]);
    check($native !== null && ($nativeType === null || (int) $native['type'] === $nativeType)
        && $ref['record_type'] === $type
        && $ref['reference'] === ($type === 'problem' ? 'R4-reset-problem-000001' : "R4-$type-000001"),
        'Native record identity or reference preservation failed.');
    if ($type === 'problem') {
        check(row(S::RESET_MAPPINGS, ['itemtype' => $class, 'items_id' => $native['id'],
            'old_reference' => 'R4-problem-000001', 'new_reference' => 'R4-reset-problem-000001']) !== null,
            'Reset mapping did not preserve the prior reference and native ID.');
    }
}
$refs = S::REFERENCES;
[$count, $unique, $items] = $DB->doQuery("SELECT COUNT(*), COUNT(DISTINCT reference), COUNT(DISTINCT itemtype, items_id) FROM $refs")->fetch_row();
check((int) $count === 19 && $count === $unique && $unique === $items, 'Reference uniqueness or fixture row count failed.');
echo 'PASS: Unattended CLI reservation, native IDs, reset mappings, retained references and success audits reconcile', PHP_EOL;
