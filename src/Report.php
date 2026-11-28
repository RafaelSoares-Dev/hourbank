<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use DateTimeImmutable;
use DbUtils;
use Glpi\Application\View\TemplateRenderer;
use Glpi\RichText\RichText;
use Session;
use TicketTask;

/** Page "Hour bank": balance of the contracts visible in the active entities. */
final class Report
{
    /** Active configurations whose contract the user can see. */
    public static function visibleConfigs(): array
    {
        global $DB;

        $iterator = $DB->request([
            'SELECT'     => ['c.id', 'k.name AS contract_name', 'k.entities_id'],
            'FROM'       => Config::getTable() . ' AS c',
            'INNER JOIN' => [
                'glpi_contracts AS k' => ['ON' => ['c' => 'contracts_id', 'k' => 'id']],
            ],
            'WHERE'      => [
                'c.is_active'  => 1,
                'k.is_deleted' => 0,
            ] + (new DbUtils())->getEntitiesRestrictCriteria('k', '', '', true),
            'ORDER'      => ['k.name'],
        ]);
        $out = [];
        foreach ($iterator as $row) {
            $out[(int) $row['id']] = [
                'id'       => (int) $row['id'],
                'contract' => (string) $row['contract_name'],
                'entity'   => Hours::entityName((int) $row['entities_id']),
                'entities_id' => (int) $row['entities_id'],
            ];
        }
        return $out;
    }

    public static function show(array $get): void
    {
        $configs = self::visibleConfigs();
        $selected = (int) ($get['config'] ?? 0);
        if (!isset($configs[$selected])) {
            $selected = (int) (array_key_first($configs) ?? 0);
        }
        $data = null;
        if ($selected > 0) {
            $config = new Config();
            $config->getFromDB($selected);
            $tz = Hours::timezone($config);
            $now = new DateTimeImmutable('now', $tz);
            $month = (string) ($get['month'] ?? $now->format('Y-m'));
            $summary = Hours::month($config, $month, $now);
            $filters = self::filters($get);
            $data = [
                'config'   => $config->fields,
                'timezone' => $tz->getName(),
                'summary'  => $summary,
                'chart'    => self::chart(Hours::lastMonths($config, 12, $now), $summary['month'], (int) $config->fields['alert_threshold_minutes'] * 60, $now->format('Y-m')),
                'current'  => $now->format('Y-m'),
                'filters'  => $filters,
                'tasks'    => Session::haveRight(Config::$rightname, Config::RIGHT_TASKS)
                    ? self::taskRows($config, $summary['month'], $filters)
                    : null,
                'descriptions' => self::canSeeDescriptions(),
                'dashboard'    => Dashboard::canOpen(),
                'contract'     => $configs[$selected]['contract'],
                'month_label'  => self::monthLabel(Hours::monthStart($config, $summary['month'])),
                'alert_seconds' => (int) $config->fields['alert_threshold_minutes'] * 60,
                'status'       => self::status($summary, (int) $config->fields['alert_threshold_minutes'] * 60, $summary['month'] === $now->format('Y-m')),
                'prev'         => Hours::monthStart($config, $summary['month'])->modify('-1 month')->format('Y-m'),
                'next'         => $summary['month'] < $now->format('Y-m')
                    ? Hours::monthStart($config, $summary['month'])->modify('+1 month')->format('Y-m')
                    : null,
            ];
        }
        TemplateRenderer::getInstance()->display('@hourbank/report.html.twig', [
            'configs'  => $configs,
            'selected' => $selected,
            'data'     => $data,
        ]);
    }

    /**
     * Last 12 months as columns (oldest first): height in % of the scale, the
     * allowance line, short and long month names.
     */
    public static function chart(array $months, string $selected, int $alert_seconds = 0, string $current = ''): array
    {
        $months = array_reverse($months);
        $top = 1;
        foreach ($months as $m) {
            $top = max($top, $m['allowance_seconds'], $m['committed_seconds']);
        }
        $top = (int) ceil($top * 1.1);
        $allowance = (int) ($months[array_key_last($months)]['allowance_seconds'] ?? 0);
        $cols = [];
        $steps = false;
        foreach ($months as $m) {
            $first = new DateTimeImmutable($m['month'] . '-01');
            $cols[] = $m + [
                'height'   => round($m['used_seconds'] * 100 / $top, 2),
                'rheight'  => round((int) ($m['reserve']['seconds'] ?? 0) * 100 / $top, 2),
                'over'     => $m['balance_seconds'] < 0,
                // same color rule as the status badge (green / yellow / red)
                'color'    => self::status($m, $alert_seconds, $m['month'] === $current)['color'],
                'short'    => self::monthLabel($first, 'LLL'),
                'year'     => $first->format('Y'),
                'long'     => self::monthLabel($first),
                'selected' => $m['month'] === $selected,
                // allowance of the month: the line follows it month by month
                'line'     => $m['allowance_seconds'] > 0 ? round($m['allowance_seconds'] * 100 / $top, 2) : null,
            ];
            $steps = $steps || $m['allowance_seconds'] !== $allowance;
        }
        return [
            'cols'      => $cols,
            'allowance' => $allowance,
            'line'      => $allowance > 0 ? round($allowance * 100 / $top, 2) : null,
            // the allowance changed in the period: one line per month instead of one line
            'steps'     => $steps,
        ];
    }

    /** "novembro de 2026", "November 2026"... in the user's language. */
    public static function monthLabel(DateTimeImmutable $first, string $pattern = 'LLLL yyyy'): string
    {
        if (class_exists(\IntlDateFormatter::class)) {
            $fmt = new \IntlDateFormatter((string) ($_SESSION['glpilanguage'] ?? 'en_GB'), \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, $first->getTimezone(), null, $pattern);
            $label = $fmt->format($first);
            if (is_string($label) && $label !== '') {
                return mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1);
            }
        }
        return $first->format('m/Y');
    }

    /**
     * Status of the month, shown with icon and label (never color alone):
     * overage, near the alert limit (current month), within the allowance.
     * Color standard of the plugin: these three colors mean only the status, and every
     * element about the month situation uses them (badge, balance, meter, chart bars);
     * reserve = same color, lighter; free = gray; other data = neutral gray.
     *
     * @return array{label: string, icon: string, color: string}
     */
    public static function status(array $summary, int $alert_seconds, bool $current): array
    {
        if ($summary['balance_seconds'] < 0) {
            return ['label' => __('Over the allowance', 'hourbank'), 'icon' => 'ti-alert-octagon', 'color' => 'red'];
        }
        if ($current && $summary['balance_seconds'] <= $alert_seconds) {
            return ['label' => __('Near the limit', 'hourbank'), 'icon' => 'ti-alert-triangle', 'color' => 'yellow'];
        }
        return ['label' => __('Within the allowance', 'hourbank'), 'icon' => 'ti-circle-check', 'color' => 'green'];
    }

    /** @return array{category: int|null, level: int|int[]|null} */
    public static function filters(array $get): array
    {
        return [
            'category' => isset($get['category']) && $get['category'] !== '' ? (int) $get['category'] : null,
            // a group id, or "mygroups" (GLPI dashboard filter): the groups of the user
            'level'    => !isset($get['level']) || $get['level'] === '' ? null
                : ($get['level'] === 'mygroups' ? array_map('intval', $_SESSION['glpigroups'] ?? []) : (int) $get['level']),
        ];
    }

    /**
     * Tasks of a level (group id or list of ids) and of a category with its
     * sub-categories (same rule as the GLPI dashboard filters).
     */
    public static function filterTasks(array $tasks, array $filters): array
    {
        $categories = ($filters['category'] ?? null) !== null ? array_map('intval', getSonsOf('glpi_itilcategories', $filters['category'])) : null;
        $levels = ($filters['level'] ?? null) === null ? null : (is_array($filters['level']) ? $filters['level'] : [$filters['level']]);
        return array_values(array_filter($tasks, static fn($t)
            => ($categories === null || in_array($t['itilcategories_id'], $categories, true))
            && ($levels === null || in_array($t['groups_id_tech'], $levels, true))));
    }

    /**
     * Period from / to (dates "Y-m-d", both included) in the time zone of the
     * contract: [start, end exclusive], or null when invalid (at most 3 years).
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null
     */
    public static function period(Config $config, $from, $to): ?array
    {
        $tz = Hours::timezone($config);
        $from = substr(trim((string) $from), 0, 10);
        $to = substr(trim((string) $to), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            return null;
        }
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from, $tz);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to, $tz);
        if (!$start || !$end || $start->format('Y-m-d') !== $from || $end->format('Y-m-d') !== $to || $end < $start) {
            return null;
        }
        if ($start->diff($end)->days > 1096) {
            $start = $end->modify('-1096 days');
        }
        return [$start, $end->modify('+1 day')];
    }

    public static function canSeeDescriptions(): bool
    {
        return Session::haveRight(Config::$rightname, Config::RIGHT_DESCRIPTIONS);
    }

    /**
     * Tasks of a month for the list and the CSV. The description is filled only with
     * the "See task descriptions" right, and for a private task only if the user may
     * also see private tasks in GLPI.
     */
    public static function taskRows(Config $config, string $month, array $filters, ?array $period = null): array
    {
        $first = Hours::monthStart($config, $month);
        [$from, $to] = $period ?? [$first, $first->modify('first day of next month')];
        $with_text = self::canSeeDescriptions();
        $see_private = Session::haveRight('task', TicketTask::SEEPRIVATE);
        $rows = [];
        foreach (self::filterTasks(Hours::tasks($config, $from, $to, $with_text), $filters) as $t) {
            $text = '';
            if ($with_text && (!$t['is_private'] || $see_private)) {
                $text = RichText::getTextFromHtml($t['content'], false, true);
            }
            $rows[] = [
                'tickets_id'  => $t['tickets_id'],
                'ticket_name' => $t['ticket_name'],
                'datetime'    => $t['datetime'],
                'date_display' => (string) \Html::convDateTime($t['datetime']),
                'level'       => Hours::levelLabel($t['groups_id_tech']),
                'groups_id'   => $t['groups_id_tech'],
                'category'    => $t['itilcategories_id'] > 0 ? (string) \Dropdown::getDropdownName('glpi_itilcategories', $t['itilcategories_id']) : __('No category', 'hourbank'),
                'seconds'     => $t['seconds'],
                'is_private'  => $t['is_private'],
                'description' => $text,
                'short'       => mb_strimwidth($text, 0, 300, '…'),
            ];
        }
        return $rows;
    }
}
