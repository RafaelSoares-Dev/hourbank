<?php

/**
 * @license GPL-3.0-or-later
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Hourbank\Config;

Session::checkRight(Config::$rightname, UPDATE);

$contracts_id = (int) ($_POST['contracts_id'] ?? 0);
$contract = new Contract();
if (!$contract->getFromDB($contracts_id) || !$contract->canViewItem()) {
    throw new AccessDeniedHttpException();
}

if (isset($_POST['save'])) {
    $input = array_intersect_key($_POST, array_flip([
        'is_active', 'monthly_hours', 'allowance', 'include_subentities', 'calendars_id',
        'daily_reserve_hours', 'reserve_itilcategories_id', 'extra_workdays', 'reserve_title_prefix', 'alert_threshold_hours',
        'alert_users', '_alert_users_defined', 'alert_groups', '_alert_groups_defined', 'alert_emails',
        'alert_ticket_itilcategories_id', 'alert_ticket_users_id_requester', 'alert_ticket_groups_id_assign',
    ]));
    $input['alert_by_email'] = (int) !empty($_POST['alert_by_email']);
    $input['alert_by_ticket'] = (int) !empty($_POST['alert_by_ticket']);
    $input['is_active'] = (int) !empty($_POST['is_active']);
    $input['include_subentities'] = (int) !empty($_POST['include_subentities']);
    $input['calendars_id'] = (int) ($input['calendars_id'] ?? 0);
    $input['reserve_itilcategories_id'] = (int) ($input['reserve_itilcategories_id'] ?? 0);

    $config = Config::forContract($contracts_id);
    if ($config === null) {
        $config = new Config();
        $ok = (bool) $config->add(['contracts_id' => $contracts_id] + $input);
    } else {
        $ok = $config->update(['id' => $config->getID()] + $input);
    }
    if ($ok) {
        Session::addMessageAfterRedirect(htmlescape(__('Hour bank settings saved.', 'hourbank')), false, INFO);
    }
}
Html::back();
