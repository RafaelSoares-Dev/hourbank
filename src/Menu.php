<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use CommonGLPI;
use Session;

/** Entry "Hour bank" in the Management menu. */
class Menu extends CommonGLPI
{
    public static function getMenuName()
    {
        return __('Hour bank', 'hourbank');
    }

    public static function getMenuContent()
    {
        if (!Session::haveRight(Config::$rightname, READ)) {
            return false;
        }
        return [
            'title' => self::getMenuName(),
            'page'  => '/plugins/hourbank/front/dashboard.php',
            'icon'  => Config::getIcon(),
        ];
    }
}
