<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use Notification;
use NotificationTarget;
use User;

/**
 * E-mail of the limit alert (GLPI notification "Hour bank: alert limit reached").
 *
 * Recipients: the users, groups and other e-mail addresses chosen on the contract.
 * The template can be changed in Setup > Notifications > Notification templates.
 *
 * @extends NotificationTarget<Config>
 */
class NotificationTargetConfig extends NotificationTarget
{
    public const EVENT = 'limit';

    /** Target "Recipients chosen on the contract" (type Notification::USER_TYPE). */
    public const RECIPIENTS = 4201;

    public function getEvents()
    {
        return [self::EVENT => __('Hour bank: alert limit reached', 'hourbank')];
    }

    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::RECIPIENTS, __('Recipients chosen on the contract (hour bank)', 'hourbank'));
    }

    public function addSpecificTargets($data, $options)
    {
        if ((int) $data['type'] !== Notification::USER_TYPE || (int) $data['items_id'] !== self::RECIPIENTS) {
            return;
        }
        $config = $this->obj;
        foreach (Config::idList($config->fields['alert_users'] ?? '') as $users_id) {
            $user = new User();
            if ($user->getFromDB($users_id)) {
                $this->addToRecipientsList([
                    'users_id' => $users_id,
                    'email'    => $user->getDefaultEmail(),
                    'language' => $user->fields['language'],
                ]);
            }
        }
        foreach (Config::idList($config->fields['alert_groups'] ?? '') as $groups_id) {
            $this->addForGroup(0, $groups_id);
        }
        foreach (Config::emailList((string) ($config->fields['alert_emails'] ?? '')) as $email) {
            $this->addToRecipientsList(['email' => $email, 'usertype' => self::EXTERNAL_USER]);
        }
    }

    public function addDataForTemplate($event, $options = [])
    {
        $s = $options['summary'] ?? [];
        $limit = (int) ($options['limit'] ?? 0);
        $hm = fn($sec) => Hours::hm((int) $sec);
        $first = Hours::monthStart($this->obj, (string) ($s['month'] ?? date('Y-m')));
        $over = (int) ($s['balance_seconds'] ?? 0) < 0;

        $this->data['##hourbank.title##'] = sprintf(__('Hour bank alert - %1$s - %2$s', 'hourbank'), $options['contract'] ?? '', $first->format('m/Y'));
        $this->data['##hourbank.message##'] = sprintf(
            __('The hour bank balance reached %1$s used hours and the alert is set to warn when the free balance is %2$s.', 'hourbank'),
            $hm($s['used_seconds'] ?? 0),
            $hm($limit),
        );
        $this->data['##hourbank.contract##'] = (string) ($options['contract'] ?? '');
        $this->data['##hourbank.month##'] = Report::monthLabel($first);
        $this->data['##hourbank.allowance##'] = $hm($s['allowance_seconds'] ?? 0);
        $this->data['##hourbank.used##'] = $hm($s['used_seconds'] ?? 0);
        $this->data['##hourbank.reserve##'] = $hm($s['reserve']['seconds'] ?? 0);
        $this->data['##hourbank.committed##'] = $hm($s['committed_seconds'] ?? 0);
        $this->data['##hourbank.balance##'] = $hm(abs((int) ($s['balance_seconds'] ?? 0)));
        $this->data['##hourbank.limit##'] = $hm($limit);
        $this->data['##hourbank.url##'] = (string) ($options['url'] ?? '');
        $this->data['##lang.hourbank.balance##'] = $over ? __('Overage', 'hourbank') : __('Free balance', 'hourbank');

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            if (!isset($this->data[$tag])) {
                $this->data[$tag] = $values['label'];
            }
        }
    }

    public function getTags()
    {
        $tags = [
            'hourbank.title'     => __('Title', 'hourbank'),
            'hourbank.message'   => __('Message', 'hourbank'),
            'hourbank.contract'  => __('Contract', 'hourbank'),
            'hourbank.month'     => __('Month', 'hourbank'),
            'hourbank.allowance' => __('Monthly allowance', 'hourbank'),
            'hourbank.used'      => __('Used hours', 'hourbank'),
            'hourbank.reserve'   => __('Reserve', 'hourbank'),
            'hourbank.committed' => __('Committed', 'hourbank'),
            'hourbank.balance'   => __('Free balance', 'hourbank'),
            'hourbank.limit'     => __('Alert limit (free balance)', 'hourbank'),
            'hourbank.url'       => __('Detailed report', 'hourbank'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true, 'lang' => true]);
        }
        asort($this->tag_descriptions);
    }

    /** Notification, template (with its default translation) and target, created once. */
    public static function install(): void
    {
        global $DB;
        $itemtype = Config::class;
        if ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => $itemtype, 'event' => self::EVENT], 'LIMIT' => 1])->count()) {
            return;
        }
        $template = new \NotificationTemplate();
        $templates_id = (int) $template->add(['name' => __('Hour bank: alert limit reached', 'hourbank'), 'itemtype' => $itemtype]);
        if ($templates_id <= 0) {
            return;
        }
        $row = static fn(string $label, string $tag) => '<tr><th style="text-align:left;padding:2px 12px 2px 0">##lang.hourbank.' . $label . '##</th><td>##hourbank.' . $tag . '##</td></tr>';
        (new \NotificationTemplateTranslation())->add([
            'notificationtemplates_id' => $templates_id,
            'language'                 => '',
            'subject'                  => '##hourbank.title##',
            'content_text'             => "##hourbank.message##\n\n"
                . "##lang.hourbank.contract##: ##hourbank.contract##\n##lang.hourbank.month##: ##hourbank.month##\n"
                . "##lang.hourbank.allowance##: ##hourbank.allowance##\n##lang.hourbank.used##: ##hourbank.used##\n"
                . "##lang.hourbank.reserve##: ##hourbank.reserve##\n##lang.hourbank.committed##: ##hourbank.committed##\n"
                . "##lang.hourbank.balance##: ##hourbank.balance##\n\n##hourbank.url##",
            'content_html'             => '<p>##hourbank.message##</p><table>'
                . $row('contract', 'contract') . $row('month', 'month') . $row('allowance', 'allowance') . $row('used', 'used')
                . $row('reserve', 'reserve') . $row('committed', 'committed') . $row('balance', 'balance')
                . '</table><p><a href="##hourbank.url##">##lang.hourbank.url##</a></p>',
        ]);
        $notification = new Notification();
        $notifications_id = (int) $notification->add([
            'name'         => __('Hour bank: alert limit reached', 'hourbank'),
            'entities_id'  => 0,
            'is_recursive' => 1,
            'is_active'    => 1,
            'itemtype'     => $itemtype,
            'event'        => self::EVENT,
        ]);
        if ($notifications_id <= 0) {
            return;
        }
        (new \Notification_NotificationTemplate())->add([
            'notifications_id'         => $notifications_id,
            'notificationtemplates_id' => $templates_id,
            'mode'                     => \Notification_NotificationTemplate::MODE_MAIL,
        ]);
        (new NotificationTarget())->add([
            'notifications_id' => $notifications_id,
            'type'             => Notification::USER_TYPE,
            'items_id'         => self::RECIPIENTS,
        ]);
    }

    public static function uninstall(): void
    {
        global $DB;
        $itemtype = Config::class;
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => $itemtype]]) as $n) {
            $DB->delete('glpi_notificationtargets', ['notifications_id' => $n['id']]);
            $DB->delete('glpi_notifications_notificationtemplates', ['notifications_id' => $n['id']]);
        }
        $DB->delete('glpi_notifications', ['itemtype' => $itemtype]);
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => 'glpi_notificationtemplates', 'WHERE' => ['itemtype' => $itemtype]]) as $t) {
            $DB->delete('glpi_notificationtemplatetranslations', ['notificationtemplates_id' => $t['id']]);
        }
        $DB->delete('glpi_notificationtemplates', ['itemtype' => $itemtype]);
        $DB->delete('glpi_queuednotifications', ['itemtype' => $itemtype]);
    }
}
