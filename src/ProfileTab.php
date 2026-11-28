<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use CommonGLPI;
use Html;
use Profile;
use Session;

/** Tab "Hour bank" on the GLPI profile: Read / Update rights. */
class ProfileTab extends CommonGLPI
{
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Profile && $item->getID() > 0 && Session::haveRight('profile', READ)) {
            return self::createTabEntry(Config::getTypeName(), 0, $item::class, Config::getIcon());
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Profile) {
            return true;
        }
        $canedit = Session::haveRight('profile', UPDATE);
        echo "<div class='spaced'>";
        if ($canedit) {
            echo "<form method='post' action='" . htmlescape(Profile::getFormURL()) . "'>";
        }
        $item->displayRightsChoiceMatrix([
            [
                'itemtype' => Config::class,
                'label'    => __('Hour bank of the entities of this profile', 'hourbank'),
                'field'    => Config::$rightname,
            ],
        ], [
            'canedit'       => $canedit,
            'default_class' => 'tab_bg_2',
            'title'         => Config::getTypeName(),
        ]);
        if ($canedit) {
            echo "<div class='center'>";
            echo Html::hidden('id', ['value' => $item->getID()]);
            echo Html::submit(_sx('button', 'Save'), ['name' => 'update', 'class' => 'btn btn-primary']);
            echo '</div>';
            Html::closeForm();
        }
        echo '</div>';
        return true;
    }
}
