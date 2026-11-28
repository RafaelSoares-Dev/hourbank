<?php

/**
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Hourbank\Config;
use GlpiPlugin\Hourbank\Menu;
use GlpiPlugin\Hourbank\Report;

Session::checkRight(Config::$rightname, READ);

Html::header(Menu::getMenuName(), '', 'management', Menu::class);
Report::show($_GET);
Html::footer();
