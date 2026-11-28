<?php

/**
 * Hour Bank (hourbank) - GLPI plugin.
 *
 * Monthly hour allowance per GLPI contract, consumed automatically by the
 * duration of the ticket tasks already recorded in GLPI (no extra input).
 *
 * @license GPL-3.0-or-later
 */

use Glpi\Plugin\Hooks;
use GlpiPlugin\Hourbank\Config;
use GlpiPlugin\Hourbank\Dashboard;
use GlpiPlugin\Hourbank\Menu;
use GlpiPlugin\Hourbank\ProfileTab;

define('PLUGIN_HOURBANK_VERSION', '0.24.5');
define('PLUGIN_HOURBANK_MIN_GLPI', '11.0.0');
// Highest GLPI version tested in the labs; raise only after testing a new one.
define('PLUGIN_HOURBANK_MAX_GLPI', '12.0.99');

function plugin_version_hourbank(): array
{
    return [
        'name'         => __('Hour bank', 'hourbank'),
        'version'      => PLUGIN_HOURBANK_VERSION,
        'author'       => 'Rafael Soares',
        'license'      => 'GPLv3+',
        'homepage'     => 'https://github.com/RafaelSoares-Dev/hourbank',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_HOURBANK_MIN_GLPI,
                'max' => PLUGIN_HOURBANK_MAX_GLPI,
            ],
            'php'  => ['min' => '8.2'],
        ],
    ];
}

function plugin_init_hourbank(): void
{
    global $PLUGIN_HOOKS;

    if (!Plugin::isPluginActive('hourbank')) {
        return;
    }

    Plugin::registerClass(Config::class, ['addtabon' => ['Contract'], 'notificationtemplates_types' => true]);
    Plugin::registerClass(ProfileTab::class, ['addtabon' => ['Profile']]);

    // A session opened before the install does not know the plugin right: load it once,
    // so nobody has to log out and in again to see the menu and the cards.
    if (isset($_SESSION['glpiactiveprofile']['id']) && !isset($_SESSION['glpiactiveprofile'][Config::$rightname])) {
        Config::loadSessionRight();
    }

    // Styles of the plugin page and of its dashboard cards
    $PLUGIN_HOOKS[Hooks::ADD_CSS]['hourbank'] = 'css/hourbank.css';
    // Filters of the tasks card (cards are loaded by AJAX)
    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['hourbank'] = 'js/hourbank.js';
    // Cards and widget types for the GLPI dashboards (only while the plugin is active)
    $PLUGIN_HOOKS[Hooks::DASHBOARD_CARDS]['hourbank'] = Dashboard::class . '::cards';
    $PLUGIN_HOOKS[Hooks::DASHBOARD_TYPES]['hourbank'] = Dashboard::class . '::types';
    // The "Hour bank" dashboard follows the "Read balance" right of each profile
    // (rights are saved one by one as ProfileRight items by GLPI)
    $PLUGIN_HOOKS[Hooks::ITEM_ADD]['hourbank'] = ['ProfileRight' => Dashboard::class . '::profileChanged'];
    $PLUGIN_HOOKS[Hooks::ITEM_UPDATE]['hourbank'] = ['ProfileRight' => Dashboard::class . '::profileChanged'];
    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['hourbank'] = ['Profile' => Dashboard::class . '::profileChanged'];
    // The "Hour bank" dashboard is removed only by uninstalling the plugin
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_PURGE]['hourbank'] = [Glpi\Dashboard\Dashboard::class => Dashboard::class . '::preventDelete'];

    if (Session::haveRight(Config::$rightname, READ)) {
        $PLUGIN_HOOKS[Hooks::MENU_TOADD]['hourbank'] = ['management' => Menu::class];
    }
}
