<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use CommonDBTM;
use CommonGLPI;
use ReflectionProperty;

// Config needs its own $rightname. PHP requires it to be declared like in CommonGLPI (typed in
// GLPI 12, not in GLPI 11), so the running GLPI is checked. It is declared in this parent class,
// not in a trait: before PHP 8.5 a trait property with another default value is refused.
if ((new ReflectionProperty(CommonGLPI::class, 'rightname'))->hasType()) {
    require_once __DIR__ . '/../compat/typed-configbase.php';
} else {
    abstract class ConfigBase extends CommonDBTM
    {
        public static $rightname = 'plugin_hourbank';
    }
}
