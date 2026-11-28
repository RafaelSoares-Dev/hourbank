<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

// GLPI 12 typed the inherited properties ($rightname, $dohistory); GLPI 11 did not.
// PHP requires the same declaration as the parent, so one variant is loaded per version.
if (version_compare(GLPI_VERSION, '12.0.0-dev', '>=')) {
    require_once __DIR__ . '/../compat/glpi12-properties.php';
} else {
    trait HourbankProperties
    {
        public static $rightname = 'plugin_hourbank';

        public $dohistory = true;
    }
}
