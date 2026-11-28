<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use CommonGLPI;
use Contract;
use Glpi\Application\View\TemplateRenderer;
use Session;

/**
 * Hour bank settings of one GLPI contract (tab "Hour bank" on the contract).
 */
class Config extends ConfigBase
{
    public function __construct()
    {
        parent::__construct();
        // set here, not declared: $dohistory is typed in GLPI 12 and not in GLPI 11
        $this->dohistory = true;
    }

    /** See the list of tasks (ticket, title, date, level, hours). */
    public const RIGHT_TASKS = 256;

    /** See the description of the tasks (private ones also need the GLPI right to see private tasks). */
    public const RIGHT_DESCRIPTIONS = 512;

    /** Right of the active profile, read from the database, into the session (and menu rebuilt). */
    public static function loadSessionRight(): void
    {
        global $DB;
        $row = $DB->request([
            'SELECT' => 'rights',
            'FROM'   => 'glpi_profilerights',
            'WHERE'  => ['profiles_id' => (int) $_SESSION['glpiactiveprofile']['id'], 'name' => static::$rightname],
        ])->current();
        $_SESSION['glpiactiveprofile'][static::$rightname] = (int) ($row['rights'] ?? 0);
        unset($_SESSION['glpimenu']);
    }

    public static function getTypeName($nb = 0)
    {
        return __('Hour bank', 'hourbank');
    }

    public static function getIcon()
    {
        return 'ti ti-hourglass';
    }

    public function getRights($interface = 'central')
    {
        return [
            READ                     => __('Read balance', 'hourbank'),
            self::RIGHT_TASKS        => __('See tasks', 'hourbank'),
            self::RIGHT_DESCRIPTIONS => __('See task descriptions', 'hourbank'),
            UPDATE                   => __('Configure', 'hourbank'),
        ];
    }

    public static function canCreate(): bool
    {
        return Session::haveRight(static::$rightname, UPDATE);
    }

    public static function canPurge(): bool
    {
        return Session::haveRight(static::$rightname, UPDATE);
    }

    /** The contract of this configuration, or null. */
    public function getContract(): ?Contract
    {
        $contract = new Contract();
        return $contract->getFromDB((int) ($this->fields['contracts_id'] ?? 0)) ? $contract : null;
    }

    // The configuration follows the visibility of its contract (entities).
    public function canViewItem(): bool
    {
        $contract = $this->getContract();
        return $contract !== null && $contract->canViewItem();
    }

    public function canUpdateItem(): bool
    {
        return $this->canViewItem();
    }

    public function canCreateItem(): bool
    {
        return $this->canViewItem();
    }

    public function canPurgeItem(): bool
    {
        return $this->canViewItem();
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Contract && !$withtemplate && $item->getID() > 0 && self::canView()) {
            return self::createTabEntry(self::getTypeName(), 0, $item::class, self::getIcon());
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Contract) {
            self::showForContract($item);
        }
        return true;
    }

    public static function forContract(int $contracts_id): ?self
    {
        $config = new self();
        return $config->getFromDBByCrit(['contracts_id' => $contracts_id]) ? $config : null;
    }

    public static function showForContract(Contract $contract): void
    {
        $config = self::forContract($contract->getID());
        $fields = $config->fields ?? [
            'id'                        => 0,
            'is_active'                 => 1,
            'monthly_minutes'           => 0,
            'include_subentities'       => 0,
            'calendars_id'              => 0,
            'extra_workdays'            => '',
            'daily_reserve_minutes'     => 0,
            'reserve_itilcategories_id' => 0,
            'reserve_title_prefix'      => '',
            'alert_threshold_minutes'   => 1200,
            'alert_by_email'            => 1,
            'alert_users'               => '[]',
            'alert_groups'              => '[]',
            'alert_emails'              => '',
            'alert_by_ticket'           => 0,
            'alert_ticket_itilcategories_id'  => 0,
            'alert_ticket_users_id_requester' => 0,
            'alert_ticket_groups_id_assign'   => 0,
        ];
        $probe = $config ?? new self();
        $probe->fields += $fields;
        $month = new \DateTimeImmutable('now', Hours::timezone($probe));
        $first = Hours::monthStart($probe, $month->format('Y-m'));
        $wd = Hours::workingDays($probe, $first);

        TemplateRenderer::getInstance()->display('@hourbank/config.html.twig', [
            'contract' => $contract,
            'workdays' => [
                'label'        => $first->format('m/Y'),
                'days'         => $wd['days'],
                'calendar'     => $wd['calendar'],
                'calendar_url' => $wd['calendars_id'] > 0 ? \Calendar::getFormURLWithID($wd['calendars_id']) : null,
                'extra'        => $wd['extra'],
                'warnings'     => Hours::holidayWarnings($wd['calendars_id']),
                'holiday_url'  => \Holiday::getFormURL(),
                'calendar_dropdown' => \Calendar::dropdown([
                    'name'     => 'calendars_id',
                    'value'    => (int) $fields['calendars_id'],
                    'comments' => false,
                    'readonly' => !(self::canUpdate() && $contract->canViewItem()),
                    'display'  => false,
                    'width'    => '100%',
                ]),
                'picker'       => \Html::showDateField('extra_workdays', [
                    'multiple' => true,
                    'value'    => self::dateList((string) $fields['extra_workdays']),
                    'canedit'  => self::canUpdate() && $contract->canViewItem(),
                    'display'  => false,
                    'size'     => 40,
                ]),
            ],
            'cfg'      => $fields,
            // alert of the current month: ticket already opened?
            'alert_state' => ($s = Alert::state((int) $fields['id'], $month->format('Y-m'))) && $s['date_alert'] !== null
                ? [
                    'ticket' => (int) $s['tickets_id'],
                    'url'    => (int) $s['tickets_id'] > 0 ? \Ticket::getFormURLWithID((int) $s['tickets_id']) : '',
                    'mailed' => (int) ($s['is_mailed'] ?? 0) === 1,
                    'date'   => \Html::convDateTime($s['date_alert']),
                    'active' => (int) $s['is_alerted'] === 1,
                ]
                : null,
            'notifications_url' => \Notification::getSearchURL(),
            'cron_url' => \CronTask::getSearchURL() . '?criteria[0][field]=1&criteria[0][searchtype]=contains&criteria[0][value]=' . Alert::CRON,
            'allowance' => [
                'grid' => Allowance::grid($probe, (int) $month->format('Y')),
                'year' => (int) $month->format('Y'),
                'names' => array_map(fn($m) => Report::monthLabel(new \DateTimeImmutable(sprintf('2000-%02d-01', $m)), 'LLL'), range(1, 12)),
            ],
            'hm'       => [
                'monthly' => Hours::hm((int) $fields['monthly_minutes'] * 60),
                'reserve' => Hours::hm((int) $fields['daily_reserve_minutes'] * 60),
                'alert'   => Hours::hm((int) $fields['alert_threshold_minutes'] * 60),
            ],
            'alert'    => [
                'users'  => self::idList($fields['alert_users'] ?? ''),
                'groups' => self::idList($fields['alert_groups'] ?? ''),
                'emails' => implode("\n", self::emailList((string) ($fields['alert_emails'] ?? ''))),
            ],
            'entity'   => Hours::entityName((int) $contract->fields['entities_id']),
            'canedit'  => self::canUpdate() && $contract->canViewItem(),
            'action'   => self::getFormURL(),
        ]);
    }

    /** @var array<string, int>|null allowance by month from the form, saved after add / update */
    private ?array $allowance_input = null;

    /** Form values come in hours (decimal); they are stored in minutes. */
    private function normalize(array $input): array|false
    {
        // allowance of each month: "Y-m" => "HH:MM"
        $this->allowance_input = null;
        if (isset($input['allowance']) && is_array($input['allowance'])) {
            $months = [];
            foreach ($input['allowance'] as $month => $value) {
                $minutes = self::parseHours((string) $value);
                if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $month) || $minutes === null || $minutes > 100000 * 60) {
                    Session::addMessageAfterRedirect(
                        htmlescape(sprintf(__('Invalid value: %s (use hours:minutes, e.g. 190:00)', 'hourbank'), $month . ' ' . (string) $value)),
                        false,
                        ERROR,
                    );
                    return false;
                }
                $months[(string) $month] = $minutes;
            }
            $this->allowance_input = $months;
            // the single value follows the current month (search and older readers)
            $now = (new \DateTimeImmutable('now', Hours::defaultTimezone()))->format('Y-m');
            if (isset($months[$now])) {
                $input['monthly_minutes'] = $months[$now];
            }
        }
        unset($input['allowance']);
        $hours = [
            'monthly_hours'         => ['monthly_minutes', 100000],
            'daily_reserve_hours'   => ['daily_reserve_minutes', 24],
            'alert_threshold_hours' => ['alert_threshold_minutes', 100000],
        ];
        foreach ($hours as $key => [$field, $max]) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $minutes = self::parseHours((string) $input[$key]);
            if ($minutes === null || $minutes > $max * 60) {
                Session::addMessageAfterRedirect(
                    htmlescape(sprintf(__('Invalid value: %s (use hours:minutes, e.g. 190:00)', 'hourbank'), (string) $input[$key])),
                    false,
                    ERROR,
                );
                return false;
            }
            $input[$field] = $minutes;
            unset($input[$key]);
        }
        if (isset($input['reserve_title_prefix'])) {
            $input['reserve_title_prefix'] = mb_substr(trim((string) $input['reserve_title_prefix']), 0, 100);
        }
        // Alert recipients: lists of GLPI users and groups (JSON) and extra e-mail addresses.
        foreach (['alert_users', 'alert_groups'] as $list) {
            if (array_key_exists($list, $input) || isset($input["_{$list}_defined"])) {
                $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($input[$list] ?? [])), fn($i) => $i > 0)));
                $input[$list] = json_encode($ids);
            }
            unset($input["_{$list}_defined"]);
        }
        if (isset($input['extra_workdays'])) {
            $dates = self::parseDates((string) $input['extra_workdays']);
            if ($dates === null) {
                Session::addMessageAfterRedirect(
                    htmlescape(sprintf(__('Invalid date in extra working days: %s', 'hourbank'), (string) $input['extra_workdays'])),
                    false,
                    ERROR,
                );
                return false;
            }
            $input['extra_workdays'] = implode(',', $dates);
        }
        if (isset($input['alert_emails'])) {
            $emails = preg_split('/[\s,;]+/', (string) $input['alert_emails'], -1, PREG_SPLIT_NO_EMPTY);
            $bad = array_filter($emails, fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL) === false);
            if ($bad !== []) {
                Session::addMessageAfterRedirect(
                    htmlescape(sprintf(__('Invalid e-mail address: %s', 'hourbank'), implode(', ', $bad))),
                    false,
                    ERROR,
                );
                return false;
            }
            $input['alert_emails'] = implode(',', array_unique(array_map('strtolower', $emails)));
        }
        foreach (['alert_ticket_itilcategories_id', 'alert_ticket_users_id_requester', 'alert_ticket_groups_id_assign'] as $fk) {
            if (isset($input[$fk])) {
                $input[$fk] = max(0, (int) $input[$fk]);
            }
        }
        foreach (['is_active', 'include_subentities', 'alert_by_email', 'alert_by_ticket'] as $flag) {
            if (isset($input[$flag])) {
                $input[$flag] = (int) (bool) $input[$flag];
            }
        }
        return $input;
    }

    /** "190:00", "7:30" or "190" (hours) to minutes; empty = 0; null if invalid. */
    public static function parseHours(string $value): ?int
    {
        if (trim($value) === '') {
            return 0; // an empty field means zero (e.g. no daily reserve)
        }
        if (!preg_match('/^\s*(\d{1,6})(?::([0-5]\d))?\s*$/', $value, $m)) {
            return null;
        }
        return (int) $m[1] * 60 + (int) ($m[2] ?? 0);
    }

    /** @return string[] dates (Y-m-d) stored as a comma-separated list */
    public static function dateList(string $stored): array
    {
        return array_values(array_filter(explode(',', $stored)));
    }

    /** Valid Y-m-d dates from the date picker ("2026-11-07, 2026-11-14"); null if one is invalid. */
    public static function parseDates(string $value): ?array
    {
        $dates = [];
        foreach (preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $part);
            if ($d === false || $d->format('Y-m-d') !== $part) {
                return null;
            }
            $dates[$part] = true;
        }
        $dates = array_keys($dates);
        sort($dates);
        return array_slice($dates, -500);
    }

    /** @return int[] ids stored as a JSON list */
    public static function idList(?string $json): array
    {
        $ids = json_decode((string) $json, true);
        return is_array($ids) ? array_values(array_filter(array_map('intval', $ids), fn($i) => $i > 0)) : [];
    }

    /** @return string[] extra e-mail addresses */
    public static function emailList(string $stored): array
    {
        return array_values(array_filter(explode(',', $stored)));
    }

    public function prepareInputForAdd($input)
    {
        $input = $this->normalize($input);
        if ($input === false) {
            return false;
        }
        $contract = new Contract();
        if (!$contract->getFromDB((int) ($input['contracts_id'] ?? 0)) || !$contract->canViewItem()) {
            return false;
        }
        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        unset($input['contracts_id']); // a configuration never moves to another contract
        return $this->normalize($input);
    }

    public function post_addItem()
    {
        if ($this->allowance_input !== null) {
            Allowance::save($this, $this->allowance_input);
        }
    }

    public function post_updateItem($history = true)
    {
        if ($this->allowance_input !== null) {
            Allowance::save($this, $this->allowance_input);
        }
    }

    public function cleanDBonPurge()
    {
        global $DB;
        Allowance::purge((int) $this->getID());
        $DB->delete(Alert::TABLE, ['plugin_hourbank_configs_id' => (int) $this->getID()]);
    }

    public function rawSearchOptions()
    {
        $tab = parent::rawSearchOptions();
        $tab[] = [
            'id'       => '2',
            'table'    => self::getTable(),
            'field'    => 'monthly_minutes',
            'name'     => __('Monthly allowance (minutes)', 'hourbank'),
            'datatype' => 'integer',
        ];
        $tab[] = [
            'id'       => '3',
            'table'    => self::getTable(),
            'field'    => 'daily_reserve_minutes',
            'name'     => __('Daily reserve (minutes)', 'hourbank'),
            'datatype' => 'integer',
        ];
        $tab[] = [
            'id'       => '4',
            'table'    => self::getTable(),
            'field'    => 'alert_threshold_minutes',
            'name'     => __('Alert threshold (minutes)', 'hourbank'),
            'datatype' => 'integer',
        ];
        $tab[] = [
            'id'       => '6',
            'table'    => self::getTable(),
            'field'    => 'reserve_title_prefix',
            'name'     => __('Reserve: ticket title prefix', 'hourbank'),
            'datatype' => 'string',
        ];
        return $tab;
    }
}
