<?php

/**
 * Variant of ConfigBase for a GLPI whose CommonGLPI::$rightname is typed (GLPI 12);
 * loaded by src/ConfigBase.php.
 *
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use CommonDBTM;

abstract class ConfigBase extends CommonDBTM
{
    public static string $rightname = 'plugin_hourbank';
}
