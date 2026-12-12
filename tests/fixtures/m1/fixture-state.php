<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use GlpiPlugin\Cnm1proof\ProofAccess;

if (PHP_SAPI !== 'cli' || getenv('GLPI_CUSTOMNUMBERING_M1') !== 'ALLOW_FIXTURE') {
    exit(1);
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

$database = $DB->doQuery('SELECT DATABASE() AS dbname')->fetch_assoc()['dbname'] ?? '';
if (!in_array($DB->dbhost, ['db', 'db:3306'], true) || $database !== 'glpi_customnumbering_scratch_m1'
    || GLPI_VERSION !== '12.0.2' || !Plugin::isPluginActive('cnm1proof')) {
    throw new RuntimeException('Expected the named M1 scratch fixture.');
}

$command = $argv[1] ?? null;
if ($command === 'seed') {
    $passwords = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $grants = [
        'admin' => ['configuration', 'historical', 'rotation', 'audit'],
        'audit' => ['audit'],
        'scoped' => ['historical', 'rotation'],
        'denied' => [],
    ];
    $registered = $DB->request([
        'FROM' => ProfileRight::getTable(),
        'WHERE' => ['name' => array_values(ProofAccess::RIGHTS)],
        'LIMIT' => 1,
    ]);
    if (count($registered) === 0 && !ProfileRight::addProfileRights(array_values(ProofAccess::RIGHTS))) {
        throw new RuntimeException('Could not register the native fixture profile rights.');
    }

    $profiles = [];
    foreach ($grants as $name => $areas) {
        $profile = new Profile();
        $id = $profile->getFromDBByCrit(['name' => 'CN M1 ' . $name])
            ? $profile->getID()
            : $profile->add(['name' => 'CN M1 ' . $name, 'interface' => 'central']);
        if (!$id) {
            throw new RuntimeException('Could not create fixture profile.');
        }
        $rights = [];
        foreach ($areas as $area) {
            $module = $area === 'configuration' ? Config::$rightname : ProofAccess::RIGHTS[$area];
            $rights[$module] = $area === 'audit' ? READ : UPDATE;
        }
        ProfileRight::updateProfileRights($id, $rights);
        $profiles[$name] = $id;
    }

    foreach (['admin', 'audit', 'scoped', 'denied', 'external'] as $role) {
        $external = $role === 'external';
        $input = ['name' => 'cnm1-' . $role, 'authtype' => $external ? Auth::EXTERNAL : Auth::DB_GLPI];
        if (!$external) {
            $input += ['password' => $passwords[$role], 'password2' => $passwords[$role]];
        }
        $user = new User();
        $id = $user->getFromDBbyName($input['name']) ? $user->getID() : $user->add($input);
        $profile = $profiles[$external ? 'admin' : $role];
        $assignment = [
            'users_id' => $id,
            'profiles_id' => $profile,
            'entities_id' => 0,
            'is_recursive' => $role === 'scoped' ? 0 : 1,
        ];
        $profileUser = new Profile_User();
        if (!$id || (!$profileUser->getFromDBByCrit($assignment) && !$profileUser->add($assignment))) {
            throw new RuntimeException('Could not create fixture account or grant.');
        }
        (new User())->update(['id' => $id, 'profiles_id' => $profile]);
    }

    Config::setConfigurationValues('core', ['ssovariables_id' => 1]);
    echo "Native fixture profiles and users are ready.\n";
} elseif ($command === 'snapshot') {
    $state = [Config::getConfigurationValues('plugin:customnumbering')];
    foreach (['configs', 'sequences', 'references'] as $table) {
        $state[] = iterator_to_array($DB->request([
            'FROM' => 'glpi_plugin_customnumbering_' . $table,
            'ORDER' => ['id'],
        ]), false);
    }
    echo hash('sha256', json_encode($state, JSON_THROW_ON_ERROR)) . "\n";
} elseif (in_array($command, ['revoke', 'restore'], true)) {
    $profile = new Profile();
    if (!$profile->getFromDBByCrit(['name' => 'CN M1 admin'])) {
        throw new RuntimeException('Missing fixture profile.');
    }
    ProfileRight::updateProfileRights($profile->getID(), [
        ProofAccess::RIGHTS['rotation'] => $command === 'revoke' ? 0 : UPDATE,
    ]);
} else {
    throw new RuntimeException('Unknown fixture command.');
}
