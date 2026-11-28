<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use Calendar;
use DateTimeImmutable;
use DateTimeZone;
use Dropdown;
use Glpi\DBAL\QueryExpression;

/**
 * Hour bank calculation, read live from the GLPI tasks (no copy of data).
 *
 * Rules:
 * - used time = sum of the duration of the ticket tasks, by task date, in the
 *   time zone of the configuration; private tasks count; tickets in the trash
 *   do not count;
 * - reserve (optional, current month only) = (working days of the month - working
 *   days that already have a "reserve" task) x daily reserve; a reserve task is a task
 *   in a ticket of the chosen category or whose title starts with the prefix;
 * - allowance of the month: see Allowance;
 * - committed = used + reserve; balance = allowance - committed (negative = overage).
 */
final class Hours
{
    /**
     * Time zone of the hour bank, as GLPI does without a user
     * time zone (DBmysql::guessTimezone): GLPI time zone, else the PHP server one.
     * The user's personal time zone is ignored so that every user sees the same numbers.
     */
    public static function defaultTimezone(): DateTimeZone
    {
        global $CFG_GLPI;
        $ids = DateTimeZone::listIdentifiers();
        foreach ([(string) ($CFG_GLPI['timezone'] ?? ''), (string) ini_get('date.timezone'), date_default_timezone_get()] as $tz) {
            if ($tz !== '' && $tz !== '0' && in_array($tz, $ids, true)) {
                return new DateTimeZone($tz);
            }
        }
        return new DateTimeZone('UTC');
    }

    /** The time zone of GLPI itself (no setting in the plugin, to never disagree with GLPI). */
    public static function timezone(Config $config): DateTimeZone
    {
        return self::defaultTimezone();
    }

    public static function entityName(int $entities_id): string
    {
        $entity = new \Entity();
        return $entity->getFromDB($entities_id) ? (string) $entity->fields['completename'] : '';
    }

    /** Entities whose tickets consume the contract allowance. */
    public static function entities(Config $config): array
    {
        $contract = $config->getContract();
        if ($contract === null) {
            return [];
        }
        $root = (int) $contract->fields['entities_id'];
        if (empty($config->fields['include_subentities'])) {
            return [$root];
        }
        // Walk the tree in the database (the sons cache of GLPI may be stale).
        global $DB;
        $all = [$root];
        $level = [$root];
        while ($level !== []) {
            $next = [];
            foreach ($DB->request(['SELECT' => 'id', 'FROM' => 'glpi_entities', 'WHERE' => ['entities_id' => $level]]) as $row) {
                $id = (int) $row['id'];
                if (!in_array($id, $all, true)) {
                    $all[] = $id;
                    $next[] = $id;
                }
            }
            $level = $next;
        }
        return $all;
    }

    /** First day (00:00 in the configuration time zone) of a YYYY-MM month. */
    public static function monthStart(Config $config, string $month): DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = (new DateTimeImmutable('now', self::timezone($config)))->format('Y-m');
        }
        return new DateTimeImmutable($month . '-01 00:00:00', self::timezone($config));
    }

    /**
     * Tasks with date in [$from, $to[. Each row: task id, ticket id/title/category,
     * group, seconds, local date (Y-m-d) and month (Y-m).
     */
    public static function tasks(Config $config, DateTimeImmutable $from, DateTimeImmutable $to, bool $with_content = false): array
    {
        global $DB;

        $entities = self::entities($config);
        if ($entities === []) {
            return [];
        }
        $tz = self::timezone($config);
        // The SQL window is 2 days wider (any session time zone); the exact cut is done below.
        $select = [
            'tt.id AS task_id',
            'tt.tickets_id',
            'tt.actiontime',
            'tt.groups_id_tech',
            'tt.is_private',
            't.name AS ticket_name',
            't.itilcategories_id',
            new QueryExpression('UNIX_TIMESTAMP(' . $DB->quoteName('tt.date') . ')', 'ts'),
        ];
        if ($with_content) {
            $select[] = 'tt.content';
        }
        $iterator = $DB->request([
            'SELECT'     => $select,
            'FROM'       => 'glpi_tickettasks AS tt',
            'INNER JOIN' => [
                'glpi_tickets AS t' => ['ON' => ['tt' => 'tickets_id', 't' => 'id']],
            ],
            'WHERE'      => [
                't.is_deleted'  => 0,
                't.entities_id' => $entities,
                ['tt.date' => ['>=', $from->modify('-2 days')->format('Y-m-d H:i:s')]],
                ['tt.date' => ['<', $to->modify('+2 days')->format('Y-m-d H:i:s')]],
            ],
            'ORDER'      => ['tt.date', 'tt.id'],
        ]);

        $lo = $from->getTimestamp();
        $hi = $to->getTimestamp();
        $rows = [];
        foreach ($iterator as $row) {
            $ts = (int) $row['ts'];
            if ($ts < $lo || $ts >= $hi) {
                continue;
            }
            $local = (new DateTimeImmutable('@' . $ts))->setTimezone($tz);
            $rows[] = [
                'task_id'           => (int) $row['task_id'],
                'tickets_id'        => (int) $row['tickets_id'],
                'ticket_name'       => (string) $row['ticket_name'],
                'itilcategories_id' => (int) $row['itilcategories_id'],
                'groups_id_tech'    => (int) $row['groups_id_tech'],
                'seconds'           => max(0, (int) $row['actiontime']),
                'date'              => $local->format('Y-m-d'),
                'month'             => $local->format('Y-m'),
                'datetime'          => $local->format('Y-m-d H:i'),
                'is_private'        => (int) $row['is_private'] === 1,
                'content'           => $with_content ? (string) $row['content'] : '',
            ];
        }
        return $rows;
    }

    public static function isReserveTask(Config $config, array $task): bool
    {
        $cat = (int) ($config->fields['reserve_itilcategories_id'] ?? 0);
        if ($cat > 0 && $task['itilcategories_id'] === $cat) {
            return true;
        }
        $prefix = trim((string) ($config->fields['reserve_title_prefix'] ?? ''));
        return $prefix !== ''
            && preg_match('/^\s*' . preg_quote($prefix, '/') . '(?![\p{L}\p{N}_])/iu', $task['ticket_name']) === 1;
    }

    /**
     * Working days of a month from the GLPI calendar of the configuration (working
     * week days minus holidays), or Monday to Friday when there is no calendar,
     * plus the extra working days of the contract that the calendar does not count.
     *
     * @return array{days:int, dates:list<string>, calendar:string|null, calendars_id:int, extra:int}
     */
    public static function workingDays(Config $config, DateTimeImmutable $first): array
    {
        $calendar = new Calendar();
        $use_calendar = (int) ($config->fields['calendars_id'] ?? 0) > 0
            && $calendar->getFromDB((int) $config->fields['calendars_id'])
            && $calendar->hasAWorkingDay();
        $extra_dates = array_flip(Config::dateList((string) ($config->fields['extra_workdays'] ?? '')));
        $days = 0;
        $extra = 0;
        $dates = [];
        for ($d = $first; $d->format('m') === $first->format('m'); $d = $d->modify('+1 day')) {
            if ($use_calendar) {
                // Calendar works with server-local timestamps: use noon of that date.
                $working = $calendar->isAWorkingDay(strtotime($d->format('Y-m-d') . ' 12:00:00'));
            } else {
                $working = ((int) $d->format('N')) <= 5;
            }
            if ($working) {
                $days++;
                $dates[] = $d->format('Y-m-d');
            } elseif (isset($extra_dates[$d->format('Y-m-d')])) {
                $days++;
                $extra++;
                $dates[] = $d->format('Y-m-d');
            }
        }
        return [
            'extra'        => $extra,
            'days'         => $days,
            'dates'        => $dates,
            'calendar'     => $use_calendar ? (string) $calendar->fields['name'] : null,
            'calendars_id' => $use_calendar ? $calendar->getID() : 0,
        ];
    }

    /**
     * Holidays of a GLPI calendar that GLPI will not count as expected (common typing
     * mistakes): a recurring holiday whose end (day/month) is before its start never
     * counts, because GLPI compares only day and month; a one-time holiday longer than
     * 31 days turns a whole period into days off.
     *
     * @return list<array{id: int, name: string, begin: string, end: string, problem: string}>
     */
    public static function holidayWarnings(int $calendars_id): array
    {
        global $DB;
        if ($calendars_id <= 0) {
            return [];
        }
        $warnings = [];
        $rows = $DB->request([
            'SELECT'     => ['h.id', 'h.name', 'h.begin_date', 'h.end_date', 'h.is_perpetual'],
            'FROM'       => 'glpi_holidays AS h',
            'INNER JOIN' => ['glpi_calendars_holidays AS ch' => ['ON' => ['ch' => 'holidays_id', 'h' => 'id']]],
            'WHERE'      => ['ch.calendars_id' => $calendars_id],
            'ORDER'      => 'h.begin_date',
        ]);
        foreach ($rows as $h) {
            if (empty($h['begin_date']) || empty($h['end_date'])) {
                continue;
            }
            $begin = new DateTimeImmutable((string) $h['begin_date']);
            $end = new DateTimeImmutable((string) $h['end_date']);
            $problem = '';
            if ((int) $h['is_perpetual'] === 1 && $end->format('m-d') < $begin->format('m-d')) {
                $problem = __('Recurring: GLPI never counts it, because the end (day/month) is before the start. Set the end equal to the start.', 'hourbank');
            } elseif ((int) $h['is_perpetual'] !== 1 && $begin->diff($end)->days > 31) {
                $problem = sprintf(__('It covers %d days off in a row. For a one-day holiday, set the end equal to the start.', 'hourbank'), $begin->diff($end)->days + 1);
            }
            if ($problem !== '') {
                $warnings[] = [
                    'id'      => (int) $h['id'],
                    'name'    => (string) $h['name'],
                    'begin'   => \Html::convDate($begin->format('Y-m-d')),
                    'end'     => \Html::convDate($end->format('Y-m-d')),
                    'problem' => $problem,
                ];
            }
        }
        return $warnings;
    }

    /** Summary of one month. */
    public static function month(Config $config, string $month, ?DateTimeImmutable $now = null): array
    {
        $first = self::monthStart($config, $month);
        $end = $first->modify('first day of next month');
        $now ??= new DateTimeImmutable('now', self::timezone($config));
        return self::summarize($config, self::tasks($config, $first, $end), $first, $now);
    }

    /** @param array $tasks tasks of the month starting at $first */
    public static function summarize(Config $config, array $tasks, DateTimeImmutable $first, DateTimeImmutable $now): array
    {
        $end = $first->modify('first day of next month');
        $used = 0;
        $tickets = [];
        $levels = [];
        $categories = [];
        $reserve_days = [];
        foreach ($tasks as $t) {
            $used += $t['seconds'];
            $tickets[$t['tickets_id']] = true;
            $levels[$t['groups_id_tech']] = ($levels[$t['groups_id_tech']] ?? 0) + $t['seconds'];
            $cid = $t['itilcategories_id'];
            $categories[$cid] ??= ['seconds' => 0, 'tickets' => []];
            $categories[$cid]['seconds'] += $t['seconds'];
            $categories[$cid]['tickets'][$t['tickets_id']] = true;
            if (self::isReserveTask($config, $t)) {
                $reserve_days[$t['date']] = true;
            }
        }

        $reserve = null;
        $daily = (int) ($config->fields['daily_reserve_minutes'] ?? 0);
        $now_local = $now->setTimezone($first->getTimezone());
        if ($daily > 0 && $now_local >= $first && $now_local < $end) {
            $wd = self::workingDays($config, $first);
            // only working days count: a reserve task on a weekend or holiday does not
            // cover another working day of the month
            $done = count(array_intersect($wd['dates'], array_keys($reserve_days)));
            $left = $wd['days'] - $done;
            $reserve = [
                'days_left'  => $left,
                'days_total' => $wd['days'],
                'days_done'  => $done,
                'calendar'   => $wd['calendar'],
                'seconds'    => $left * $daily * 60,
            ];
        }

        $allowance = Allowance::minutes($config, $first->format('Y-m')) * 60;
        $committed = $used + ($reserve['seconds'] ?? 0);
        $level_rows = [];
        foreach ($levels as $gid => $sec) {
            $level_rows[] = ['id' => $gid, 'label' => self::levelLabel($gid), 'seconds' => $sec];
        }
        $cat_rows = [];
        foreach ($categories as $cid => $c) {
            $cat_rows[] = [
                'id'      => $cid,
                'label'   => $cid > 0 ? (string) Dropdown::getDropdownName('glpi_itilcategories', $cid) : __('No category', 'hourbank'),
                'seconds' => $c['seconds'],
                'tickets' => count($c['tickets']),
                'percent' => $used > 0 ? round($c['seconds'] * 100 / $used, 1) : 0,
            ];
        }
        usort($cat_rows, fn($a, $b) => $b['seconds'] <=> $a['seconds']);
        usort($level_rows, fn($a, $b) => strnatcasecmp($a['label'], $b['label']));

        return [
            'month'             => $first->format('Y-m'),
            'allowance_seconds' => $allowance,
            'used_seconds'      => $used,
            'reserve'           => $reserve,
            'committed_seconds' => $committed,
            'balance_seconds'   => $allowance - $committed,
            'tasks'             => count($tasks),
            'tickets'           => count($tickets),
            'levels'            => $level_rows,
            'categories'        => $cat_rows,
        ];
    }

    /** Last $count months (most recent first), with one SQL query. */
    public static function lastMonths(Config $config, int $count = 12, ?DateTimeImmutable $now = null): array
    {
        $tz = self::timezone($config);
        $now ??= new DateTimeImmutable('now', $tz);
        $current = self::monthStart($config, $now->setTimezone($tz)->format('Y-m'));
        $oldest = $current->modify('-' . ($count - 1) . ' months');
        $by_month = [];
        foreach (self::tasks($config, $oldest, $current->modify('first day of next month')) as $t) {
            $by_month[$t['month']][] = $t;
        }
        $out = [];
        for ($m = $current; $m >= $oldest; $m = $m->modify('-1 month')) {
            $out[] = self::summarize($config, $by_month[$m->format('Y-m')] ?? [], $m, $now);
        }
        return $out;
    }

    /** "LEVEL III - Security" style group names become "Level III · Security". */
    public static function levelLabel(int $groups_id): string
    {
        if ($groups_id <= 0) {
            return __('No level', 'hourbank');
        }
        $name = (string) Dropdown::getDropdownName('glpi_groups', $groups_id);
        if (preg_match('/(?:N[IÍ]VEL|LEVEL)\s+(I{1,3}|IV|[1-4])\b\s*[-–—:]?\s*(.*)/iu', $name, $m)) {
            $rest = trim($m[2]);
            return sprintf(__('Level %s', 'hourbank'), strtoupper($m[1])) . ($rest !== '' ? ' · ' . $rest : '');
        }
        return $name;
    }

    public static function hm(int $seconds): string
    {
        $sign = $seconds < 0 ? '-' : '';
        $minutes = intdiv(abs($seconds) + 30, 60);
        return sprintf('%s%d:%02d', $sign, intdiv($minutes, 60), $minutes % 60);
    }
}
