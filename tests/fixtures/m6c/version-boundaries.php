<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

use Glpi\Toolbox\VersionParser;

$root = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || !is_file($root . '/vendor/autoload.php') || !is_file($root . '/src/Plugin.php')) {
    throw new RuntimeException('Pass an extracted official GLPI 12 release directory.');
}

require $root . '/vendor/autoload.php';
require dirname(__DIR__, 3) . '/setup.php';

// Exercise the actual GLPI gate with the same normalization used by Plugin::getGlpiVersion().
final class VersionBoundaryPlugin extends Plugin
{
    public string $version;

    public function getGlpiVersion()
    {
        return VersionParser::getNormalizedVersion($this->version, false);
    }
}

$bounds = plugin_version_customnumbering()['requirements']['glpi'];
$plugin = (new ReflectionClass(VersionBoundaryPlugin::class))->newInstanceWithoutConstructor();

foreach ([
    '11.0.9' => false,
    '11.99.99' => false,
    '12.0.0' => true,
    '12.0.0-rc1' => true, // GLPI strips recognized stability suffixes.
    '12.0.1' => true,
    '12.0.2' => true,
    '12.0.3' => true,
    '12.0.3.1' => true,
    '12.0.4' => true,
    '12.1.0' => true,
    '12.99.99' => true,
    '13.0.0-rc1' => false,
    '13.0.0' => false,
] as $version => $expected) {
    $plugin->version = $version;
    ob_start();
    try {
        $actual = $plugin->checkGlpiVersion($bounds);
    } finally {
        ob_end_clean();
    }
    if ($actual !== $expected) {
        throw new RuntimeException("Unexpected GLPI compatibility result for $version.");
    }
    printf("PASS: GLPI %s %s\n", $version, $actual ? 'accepted' : 'rejected');
}
