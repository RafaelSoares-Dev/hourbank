<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use CommonGLPI;
use CronTask;
use DateTimeImmutable;
use NotificationEvent;
use Throwable;
use Ticket;
use Toolbox;

/**
 * Limit alert of the current month (GLPI automatic action "hourbankAlert").
 *
 * Once a month per contract, when the free balance of the current month is at or
 * below the alert limit, a ticket is opened (when the contract asks for it). If the
 * balance goes back above the limit, the alert is armed again; a new month starts armed.
 * Past and future months never alert.
 */
class Alert extends CommonGLPI
{
    public const TABLE = 'glpi_plugin_hourbank_alerts';
    public const CRON = 'hourbankAlert';

    public static function getTypeName($nb = 0)
    {
        return __('Hour bank', 'hourbank');
    }

    public static function cronInfo($name): array
    {
        return ['description' => __('Hour bank: limit alert of the current month (opens a ticket)', 'hourbank')];
    }

    public static function install(): void
    {
        CronTask::register(self::class, self::CRON, HOUR_TIMESTAMP, [
            'state'   => CronTask::STATE_WAITING,
            'comment' => '',
        ]);
    }

    public static function uninstall(): void
    {
        global $DB;
        $DB->delete(CronTask::getTable(), ['itemtype' => self::class]);
    }

    /** Alert state of a configuration in the month "Y-m", or null. */
    public static function state(int $configs_id, string $month): ?array
    {
        global $DB;
        if (!$DB->tableExists(self::TABLE)) {
            return null;
        }
        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['plugin_hourbank_configs_id' => $configs_id, 'month' => $month]])->current();
        return $row ?: null;
    }

    /** Automatic action: checks the current month of every active contract. */
    public static function cronHourbankAlert(CronTask $task): int
    {
        global $DB, $CFG_GLPI;
        $done = 0;
        // the ticket is written in the GLPI default language, whoever triggered the action
        $language = $_SESSION['glpilanguage'] ?? null;
        \Session::loadLanguage((string) $CFG_GLPI['language']);
        foreach ($DB->request(['FROM' => Config::getTable(), 'WHERE' => ['is_active' => 1]]) as $row) {
            $config = new Config();
            if (!$config->getFromDB((int) $row['id'])) {
                continue;
            }
            try {
                $message = self::check($config, new DateTimeImmutable('now', Hours::timezone($config)));
            } catch (Throwable $e) {
                $message = sprintf('config %d: %s', $config->getID(), $e->getMessage());
                Toolbox::logInFile('hourbank', $message . "\n");
            }
            if ($message !== null) {
                $task->log($message);
                $done++;
            }
        }
        if ($language !== null) {
            \Session::loadLanguage((string) $language);
        }
        $task->setVolume($done);
        return $done > 0 ? 1 : 0;
    }

    /**
     * Checks one contract in the month of $now; returns what was done, or null.
     */
    public static function check(Config $config, DateTimeImmutable $now): ?string
    {
        global $DB;
        $contract = $config->getContract();
        if ($contract === null || !empty($contract->fields['is_deleted'])) {
            return null;
        }
        $month = $now->format('Y-m');
        $summary = Hours::month($config, $month, $now);
        $limit = (int) ($config->fields['alert_threshold_minutes'] ?? 0) * 60;
        if ($summary['allowance_seconds'] <= 0) {
            return null;
        }
        $reached = $summary['balance_seconds'] <= $limit;
        $id = (int) $config->getID();
        $state = self::state($id, $month);
        $where = ['plugin_hourbank_configs_id' => $id, 'month' => $month];

        if (!$reached) {
            // back above the limit: the next crossing alerts again
            if ($state && (int) $state['is_alerted'] === 1) {
                $DB->update(self::TABLE, ['is_alerted' => 0], $where);
                return sprintf(__('%1$s: balance above the limit again, alert armed', 'hourbank'), $contract->fields['name']);
            }
            return null;
        }
        $by_email = !empty($config->fields['alert_by_email']);
        $by_ticket = !empty($config->fields['alert_by_ticket']);
        if (($state && (int) $state['is_alerted'] === 1) || (!$by_email && !$by_ticket)) {
            return null;
        }

        $done = [];
        $mailed = false;
        if ($by_email) {
            // GLPI notification: queued and sent by GLPI (Setup > Notifications)
            $mailed = NotificationEvent::raiseEvent(NotificationTargetConfig::EVENT, $config, [
                'entities_id' => (int) $contract->fields['entities_id'],
                'summary'     => $summary,
                'limit'       => $limit,
                'contract'    => (string) $contract->fields['name'],
                'url'         => self::reportUrl($config, $summary['month']),
            ]);
            $done[] = $mailed ? __('e-mail sent to the GLPI queue', 'hourbank') : __('e-mail not sent (GLPI notifications are off)', 'hourbank');
        }
        $tickets_id = 0;
        if ($by_ticket) {
            $tickets_id = self::openTicket($config, $contract, $summary, $limit);
            $done[] = $tickets_id > 0
                ? sprintf(__('ticket %d opened', 'hourbank'), $tickets_id)
                : __('the alert ticket could not be opened', 'hourbank');
        }
        $message = sprintf(__('%1$s: limit reached, %2$s', 'hourbank'), $contract->fields['name'], implode(', ', $done));
        if (!$mailed && $tickets_id <= 0) {
            return $message; // nothing done: tried again at the next run
        }
        $DB->updateOrInsert(self::TABLE, [
            'is_alerted' => 1,
            'is_mailed'  => (int) $mailed,
            'tickets_id' => $tickets_id,
            'date_alert' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ], $where);
        return $message;
    }

    public static function reportUrl(Config $config, string $month): string
    {
        global $CFG_GLPI;
        return $CFG_GLPI['url_base'] . '/plugins/hourbank/front/report.php?config=' . $config->getID() . '&month=' . $month;
    }

    private static function openTicket(Config $config, \Contract $contract, array $s, int $limit): int
    {
        global $CFG_GLPI;
        $first = Hours::monthStart($config, $s['month']);
        $label = Report::monthLabel($first);
        $hm = fn(int $sec) => Hours::hm($sec);
        $rows = [
            __('Contract', 'hourbank')          => $contract->fields['name'],
            __('Month', 'hourbank')             => $label,
            __('Monthly allowance', 'hourbank') => $hm($s['allowance_seconds']),
            __('Used hours', 'hourbank')        => $hm($s['used_seconds']),
            __('Reserve', 'hourbank')           => $hm((int) ($s['reserve']['seconds'] ?? 0)),
            __('Committed', 'hourbank')         => $hm($s['committed_seconds']),
            ($s['balance_seconds'] < 0 ? __('Overage', 'hourbank') : __('Free balance', 'hourbank')) => $hm(abs($s['balance_seconds'])),
        ];
        $table = '';
        foreach ($rows as $k => $v) {
            $table .= '<tr><th style="text-align:left;padding:2px 12px 2px 0">' . htmlescape((string) $k) . '</th><td style="padding:2px 0">' . htmlescape((string) $v) . '</td></tr>';
        }
        $report = self::reportUrl($config, $s['month']);
        $content = '<p>' . htmlescape(sprintf(
            __('The hour bank balance reached %1$s used hours and the alert is set to warn when the free balance is %2$s.', 'hourbank'),
            $hm($s['used_seconds']),
            $hm($limit),
        )) . '</p><table>' . $table . '</table>'
            . '<p><a href="' . htmlescape($report) . '">' . htmlescape(__('Detailed report', 'hourbank')) . '</a></p>';
        $input = [
            'entities_id' => (int) $contract->fields['entities_id'],
            // e.g. "Hour bank alert - Contract - 11/2026"
            'name'        => sprintf(__('Hour bank alert - %1$s - %2$s', 'hourbank'), $contract->fields['name'], $first->format('m/Y')),
            'content'     => $content,
            'type'        => Ticket::DEMAND_TYPE,
            '_auto_import' => true,
        ];
        foreach ([
            'itilcategories_id'   => 'alert_ticket_itilcategories_id',
            '_users_id_requester' => 'alert_ticket_users_id_requester',
            '_groups_id_assign'   => 'alert_ticket_groups_id_assign',
        ] as $key => $field) {
            if ((int) ($config->fields[$field] ?? 0) > 0) {
                $input[$key] = (int) $config->fields[$field];
            }
        }
        $ticket = new Ticket();
        return (int) $ticket->add($input);
    }
}
