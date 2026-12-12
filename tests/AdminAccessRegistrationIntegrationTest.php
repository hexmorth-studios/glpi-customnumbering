<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Customnumbering\AdminAccess;
use GlpiPlugin\Customnumbering\StorageSchema;

if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_BUG003') !== 'ALLOW_DISPOSABLE_BETA_COPY') {
    throw new RuntimeException('Use the disposable CN-BUG-003 beta-upgrade fixture.');
}

require '/var/www/glpi/vendor/autoload.php';
(new Glpi\Kernel\Kernel())->boot();

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

check(
    GLPI_VERSION === '12.0.2' && $DB->dbhost === 'cn-bug003-db:3306'
    && $DB->doQuery('SELECT DATABASE()')->fetch_row()[0] === 'cn_bug003_beta'
    && Plugin::isPluginActive('customnumbering') && StorageSchema::isReady($DB),
    'Unexpected CN-BUG-003 database or application.'
);

function refreshTimestamps(DBmysql $db): array
{
    $timestamps = [];
    foreach ($db->request(['SELECT' => ['id', 'last_rights_update'], 'FROM' => Profile::getTable(), 'ORDER' => ['id']]) as $row) {
        $timestamps[(int) $row['id']] = $row['last_rights_update'];
    }
    return $timestamps;
}

$name = 'CN-BUG-003 Timestamp Probe';
$profile = new Profile();
$profileId = (int) ($profile->getFromDBByCrit(['name' => $name])
    ? $profile->getID() : $profile->add(['name' => $name, 'interface' => 'central']));
check($profileId > 0, 'Unable to set up the synthetic profile.');
ProfileRight::fillProfileRights($profileId);

// A timestamp ahead of the request clock exercises the strict increase required by GLPI.
$previous = (new DateTimeImmutable('+1 minute'))->format('Y-m-d H:i:s');
check($profile->update(['id' => $profileId, 'last_rights_update' => $previous]), 'Unable to set the synthetic timestamp.');
check($DB->delete(ProfileRight::getTable(), [
    'profiles_id' => $profileId, 'name' => AdminAccess::AUDIT,
]), 'Unable to prepare the missing grant.');

$before = refreshTimestamps($DB);
$otherRights = ProfileRight::getProfileRights($profileId);
AdminAccess::install($DB);

$expected = $before;
$expected[$profileId] = (new DateTimeImmutable($previous))->modify('+1 second')->format('Y-m-d H:i:s');
$after = refreshTimestamps($DB);
check($after === $expected, 'Only the affected profile should receive a newer refresh timestamp.');
$registered = ProfileRight::getProfileRights($profileId);
check((int) ($registered[AdminAccess::AUDIT] ?? -1) === 0, 'The non-admin profile must receive no new access.');
check(array_diff_key($registered, [AdminAccess::AUDIT => true]) === $otherRights, 'Existing grants must stay unchanged during registration.');

AdminAccess::install($DB);
check(refreshTimestamps($DB) === $after, 'Repeated registration must leave refresh timestamps unchanged.');
check(ProfileRight::getProfileRights($profileId) === $registered,
    'Repeated registration must leave all grant values unchanged.');

echo 'PASS: Native profile freshness, preserved grants and idempotent registration.', PHP_EOL;
