<?php

/**
 * @license GPL-3.0-or-later
 */

use Glpi\Dashboard\Grid;
use GlpiPlugin\Hourbank\Config;
use GlpiPlugin\Hourbank\Dashboard;
use GlpiPlugin\Hourbank\Menu;

// Main page of the menu: the "Hour bank" GLPI dashboard, shown by GLPI itself (same tools
// to add, move and remove cards). Without access to it, the detailed report is shown.
Session::checkRight(Config::$rightname, READ);

global $CFG_GLPI;
$report = $CFG_GLPI['root_doc'] . '/plugins/hourbank/front/report.php';
if (!Dashboard::canOpen()) {
    Html::redirect($report);
}

// GLPI loads the dashboard libraries (gridstack, charts) for pages declared like this
$CFG_GLPI['javascript']['management'][strtolower(Menu::class)]['dashboard'] = ['dashboard'];
Html::header(Menu::getMenuName(), '', 'management', Menu::class, 'dashboard');
echo '<div class="d-flex justify-content-end mb-2">'
    . '<a class="btn btn-outline-secondary" data-hb-report href="' . htmlescape($report) . '">'
    . '<i class="ti ti-report-analytics me-1"></i>' . htmlescape(__('Detailed report', 'hourbank')) . '</a></div>';
Dashboard::defaultFilters();
(new Grid(Dashboard::KEY))->show();
Html::footer();
