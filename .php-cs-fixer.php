<?php

/**
 * Coding standard of the GLPI plugins (needs a GLPI development checkout).
 *
 * @license GPL-3.0-or-later
 */

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$baseline_file = __DIR__ . '/../../PluginsPhpCsFixer.php';
if (!file_exists($baseline_file)) {
    throw new RuntimeException(sprintf('Unable to find "%s" (GLPI development checkout needed).', $baseline_file));
}
$baseline = require $baseline_file;

$finder = Finder::create()
    ->in(__DIR__)
    ->exclude(['vendor', 'var', 'tests'])
    ->name('*.php');

/** @var Config $config */
$config = $baseline($finder);

return $config->setCacheFile(__DIR__ . '/var/php-cs-fixer/.php-cs-fixer.cache');
