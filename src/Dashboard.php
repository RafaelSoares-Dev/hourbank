<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use DateTimeImmutable;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QueryExpression;
use Session;
use Throwable;

/**
 * Hour bank cards for the GLPI dashboards (users add, move, resize and remove them).
 *
 * Safety rules:
 * - nothing of GLPI is changed: cards and widget types are offered through the
 *   GLPI hooks only while the plugin is active (GLPI shows "empty card" otherwise);
 * - every card renders inside try/catch and never throws;
 * - the contract shown follows the GLPI active entity, and data is shown only with
 *   the "Read balance" right (the list of cards is cached by GLPI for all users,
 *   so it never contains contract or client names);
 * - uninstall removes our cards from every dashboard and the dashboard we created.
 */
final class Dashboard
{
    public const PREFIX = 'plugin_hourbank_';
    public const KEY = 'plugin-hourbank';
    /** Safety limit of rows in the tasks card (the CSV always has all of them) */
    public const TASK_LIMIT = 2000;
    /**
     * Cards about the consumption: they follow the exact period of the "Date" filter and
     * the level / category filters. The other cards are about the month situation
     * (allowance, balance, reserve): always the whole month where the period ends.
     */
    private const CONSUMPTION = ['used', 'categories', 'levels', 'tasks'];
    private const CONFIG = 'plugin:hourbank';
    /** 1 = 0.13.0 (8 cards), 2 = 0.14.0 (+ tasks), 3 = 0.19.0 (+ monthly allowance) */
    private const LAYOUT_VERSION = 3;

    /** Card, x, y, width, height of the ready dashboard */
    private const LAYOUT = [
        ['allowance',  0,  0,  5, 3],
        ['used',       5,  0,  5, 3],
        ['reserve',   10,  0,  5, 3],
        ['committed', 15,  0,  5, 3],
        ['balance',   20,  0,  6, 3],
        ['meter',      0,  3, 26, 3],
        ['history',    0,  6, 15, 8],
        ['categories', 15, 6, 11, 8],
        ['levels',    15, 14, 11, 6],
        ['tasks',      0, 20, 26, 8],
    ];
    private const TYPES = ['meter' => 'hourbankMeter', 'history' => 'hourbankHistory', 'categories' => 'hourbankBars', 'levels' => 'hourbankBars', 'tasks' => 'hourbankTasks'];

    /** Background color GLPI stores for a card (our cards keep their own look). */
    private const COLOR = '#FAFAFA';

    /** @return array{widgettype: string, color: string} options of one of our cards, as GLPI saves them */
    private static function cardOptions(string $kind): array
    {
        return ['widgettype' => self::TYPES[$kind] ?? 'hourbankKpi', 'color' => self::COLOR];
    }

    /** The "Hour bank" dashboard exists and the user may see it. */
    public static function canOpen(): bool
    {
        try {
            return (new \Glpi\Dashboard\Dashboard(self::KEY))->canViewCurrent();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Hook dashboard_cards */
    public static function cards($unused = null): array
    {
        $group = __('Hour bank', 'hourbank');
        $kpi = [
            'allowance' => __('Monthly allowance', 'hourbank'),
            'balance'   => __('Free balance', 'hourbank'),
            'used'      => __('Used hours', 'hourbank'),
            'reserve'   => __('Reserve', 'hourbank'),
            'committed' => __('Committed', 'hourbank'),
        ];
        $cards = [];
        foreach ($kpi as $kind => $label) {
            $cards[self::PREFIX . $kind] = [
                'widgettype' => ['hourbankKpi'],
                'group'      => $group,
                'label'      => $group . ' - ' . $label,
                'provider'   => self::class . '::provide',
                'args'       => ['kind' => $kind],
                'filters'    => in_array($kind, self::CONSUMPTION, true) ? ['dates', 'group_tech', 'itilcategory'] : ['dates'],
                'cache'      => false,
            ];
        }
        $more = [
            'meter'      => ['hourbankMeter', __('Allowance distribution', 'hourbank')],
            'history'    => ['hourbankHistory', __('Last 12 months', 'hourbank')],
            'categories' => ['hourbankBars', __('Categories of the period', 'hourbank')],
            'levels'     => ['hourbankBars', __('Hours by level', 'hourbank')],
            'tasks'      => ['hourbankTasks', __('Tasks', 'hourbank')],
        ];
        foreach ($more as $kind => [$type, $label]) {
            $cards[self::PREFIX . $kind] = [
                'widgettype' => [$type],
                'group'      => $group,
                'label'      => $group . ' - ' . $label,
                'provider'   => self::class . '::provide',
                'args'       => ['kind' => $kind],
                // GLPI dashboard filters used by the card (see CONSUMPTION)
                'filters'    => in_array($kind, self::CONSUMPTION, true) ? ['dates', 'group_tech', 'itilcategory'] : ['dates'],
                'cache'      => false,
            ];
        }
        return $cards;
    }

    /** Hook dashboard_types */
    public static function types($unused = null): array
    {
        global $CFG_GLPI;
        $pics = $CFG_GLPI['root_doc'] . '/pics/charts/';
        return [
            'hourbankKpi'     => ['label' => __('Hour bank: indicator', 'hourbank'), 'function' => self::class . '::render', 'image' => $pics . 'bignumber.png', 'width' => 6, 'height' => 3],
            'hourbankMeter'   => ['label' => __('Hour bank: distribution', 'hourbank'), 'function' => self::class . '::render', 'image' => $pics . 'hstacked.png', 'width' => 26, 'height' => 3],
            'hourbankHistory' => ['label' => __('Hour bank: 12 months', 'hourbank'), 'function' => self::class . '::render', 'image' => $pics . 'bar.png', 'width' => 15, 'height' => 6],
            'hourbankBars'    => ['label' => __('Hour bank: bars', 'hourbank'), 'function' => self::class . '::render', 'image' => $pics . 'hbar.png', 'width' => 11, 'height' => 6],
            'hourbankTasks'   => ['label' => __('Hour bank: tasks', 'hourbank'), 'function' => self::class . '::render', 'image' => $pics . 'table.png', 'width' => 26, 'height' => 8],
        ];
    }

    /**
     * Month chosen with the GLPI "Date" filter of the dashboard: the month of the end of
     * the period (never after the current month); null = current month.
     */
    public static function filterMonth($dates, DateTimeImmutable $now): ?string
    {
        if (!is_array($dates) || count($dates) !== 2 || trim((string) ($dates[1] ?? '')) === '') {
            return null;
        }
        try {
            $end = new DateTimeImmutable(substr((string) $dates[1], 0, 10), $now->getTimezone());
        } catch (Throwable $e) {
            return null;
        }
        $month = $end->format('Y-m');
        return $month < $now->format('Y-m') ? $month : null;
    }

    /**
     * Contract of the active entity and one month (current month by default),
     * computed once per request and month.
     *
     * @return array{error?: string, config?: Config, now?: DateTimeImmutable, summary?: array, alert?: int, status?: array, contract?: string, month?: string, url?: string}
     */
    public static function context($dates = null): array
    {
        global $CFG_GLPI;
        static $cache = [];
        $key = json_encode($dates);
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $ctx = &$cache[$key];
        if (!Session::haveRight(Config::$rightname, READ)) {
            return $ctx = ['error' => __('You do not have the right to see the hour bank.', 'hourbank')];
        }
        $configs = Report::visibleConfigs();
        if ($configs === []) {
            return $ctx = ['error' => __('No contract with hour bank in the active entities.', 'hourbank')];
        }
        $id = null;
        if (count($configs) === 1) {
            $id = array_key_first($configs);
        } else {
            $active = (int) ($_SESSION['glpiactive_entity'] ?? -1);
            foreach ($configs as $cid => $c) {
                if ($c['entities_id'] === $active) {
                    $id = $cid;
                    break;
                }
            }
        }
        if ($id === null) {
            return $ctx = ['error' => sprintf(__('%d contracts in the active entities: select one entity to see its hour bank.', 'hourbank'), count($configs))];
        }
        $config = new Config();
        $config->getFromDB($id);
        $now = new DateTimeImmutable('now', Hours::timezone($config));
        $month = self::filterMonth($dates, $now) ?? $now->format('Y-m');
        $summary = Hours::month($config, $month, $now);
        $alert = (int) $config->fields['alert_threshold_minutes'] * 60;
        return $ctx = [
            'config'   => $config,
            'now'      => $now,
            'summary'  => $summary,
            'alert'    => $alert,
            'status'   => Report::status($summary, $alert, $summary['month'] === $now->format('Y-m')),
            'contract' => $configs[$id]['contract'],
            'month'    => Report::monthLabel(Hours::monthStart($config, $summary['month'])),
            'url'      => $CFG_GLPI['root_doc'] . '/plugins/hourbank/front/report.php?config=' . $id . '&month=' . $summary['month'],
        ];
    }

    /** Card provider: data for one card ("kind"); never throws. */
    public static function provide(string $kind = '', array $params = []): array
    {
        try {
            $filters = $params['apply_filters'] ?? [];
            $ctx = self::context($filters['dates'] ?? null);
            if (isset($ctx['error'])) {
                return ['kind' => 'message', 'text' => $ctx['error']];
            }
            $data = ['kind' => $kind] + array_intersect_key($ctx, array_flip(['summary', 'alert', 'status', 'contract', 'month', 'url']));
            if (in_array($kind, self::CONSUMPTION, true)) {
                $use = self::consumption($ctx, $filters);
                $data['summary'] = $use['summary'];
                $data['month'] = $use['label'];
                $data['whole'] = $use['whole'];
                $data['filtered'] = $use['query'] !== [];
            }
            if ($kind === 'history') {
                $data['chart'] = Report::chart(Hours::lastMonths($ctx['config'], 12, $ctx['now']), $ctx['summary']['month'], $ctx['alert'], $ctx['now']->format('Y-m'));
            }
            if ($kind === 'tasks') {
                if (!Session::haveRight(Config::$rightname, Config::RIGHT_TASKS)) {
                    return ['kind' => 'message', 'text' => __('You do not have the right to see the tasks of the hour bank.', 'hourbank')];
                }
                // most recent first; descriptions stay on the plugin page (rights and private tasks)
                $use = self::consumption($ctx, $filters);
                $query = $use['query'];
                $rows = Report::taskRows($ctx['config'], $ctx['summary']['month'], Report::filters($query), $use['period']);
                usort($rows, static fn($a, $b) => $b['datetime'] <=> $a['datetime']);
                $data['total_tasks'] = count($rows);
                $data['tasks'] = array_slice($rows, 0, self::TASK_LIMIT);
                $data['export'] = str_replace('/report.php', '/export.php', $ctx['url']) . '&' . http_build_query($query + [
                    'from' => $use['period'][0]->format('Y-m-d'),
                    'to'   => $use['period'][1]->modify('-1 day')->format('Y-m-d'),
                ]);
            }
            return $data;
        } catch (Throwable $e) {
            return ['kind' => 'message', 'text' => __('The hour bank card could not be loaded.', 'hourbank')];
        }
    }

    /**
     * Consumption for the dashboard filters: exact period of the "Date" filter (or the
     * month of the context), technician group (= level) and category.
     *
     * @return array{summary: array, label: string, whole: bool, period: array, query: array}
     */
    private static function consumption(array $ctx, array $filters): array
    {
        static $cache = [];
        $key = json_encode([$ctx['config']->getID(), $filters]);
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $config = $ctx['config'];
        $first = Hours::monthStart($config, $ctx['summary']['month']);
        $dates = $filters['dates'] ?? null;
        $period = is_array($dates) && count($dates) === 2 ? Report::period($config, $dates[0] ?? '', $dates[1] ?? '') : null;
        $period ??= [$first, $first->modify('first day of next month')];
        $query = [];
        $group = $filters['group_tech'] ?? '';
        if ($group === 'mygroups' || (int) $group > 0) {
            $query['level'] = $group === 'mygroups' ? 'mygroups' : (int) $group;
        }
        if ((int) ($filters['itilcategory'] ?? 0) > 0) {
            $query['category'] = (int) $filters['itilcategory'];
        }
        $tasks = Report::filterTasks(Hours::tasks($config, $period[0], $period[1]), Report::filters($query));
        // a "now" before the period: no reserve in a consumption summary
        $summary = Hours::summarize($config, $tasks, Hours::monthStart($config, $period[0]->format('Y-m')), $period[0]->modify('-1 day'));
        $whole = $period[0]->format('d') === '01' && $period[1] == $period[0]->modify('first day of next month');
        $label = $whole
            ? Report::monthLabel($period[0])
            : \Html::convDate($period[0]->format('Y-m-d')) . ' – ' . \Html::convDate($period[1]->modify('-1 day')->format('Y-m-d'));
        return $cache[$key] = ['summary' => $summary, 'label' => $label, 'whole' => $whole, 'period' => $period, 'query' => $query];
    }

    /** Widget function of our four widget types; never throws. */
    public static function render(array $p = []): string
    {
        try {
            // background color chosen in "Edit card" (the default one keeps the GLPI card look)
            $color = strtoupper((string) ($p['color'] ?? ''));
            $style = null;
            if (preg_match('/^#[0-9A-F]{6}$/', $color) && !in_array($color, [self::COLOR, '#FFFFFF'], true)) {
                $style = ['bg' => $color, 'fg' => \Toolbox::getFgColor($color, 100)];
            }
            $html = TemplateRenderer::getInstance()->render('@hourbank/dashboard.html.twig', ['p' => $p, 'custom' => $style]);
            // GLPI reloads the cards whose ".card" has the class "filter-<id>" when that filter changes
            $classes = implode(' ', array_map(static fn($f) => 'filter-' . preg_replace('/[^a-z_]/', '', (string) $f), (array) ($p['filters'] ?? [])));
            return $classes === '' ? $html : (string) preg_replace('/class="card(?=[\s"])/', 'class="card ' . $classes, $html, 1);
        } catch (Throwable $e) {
            return '<div class="card h-100"><div class="card-body text-muted small">'
                . htmlescape(__('The hour bank card could not be loaded.', 'hourbank')) . '</div></div>';
        }
    }

    /**
     * Ready dashboard "Hour bank" with the same layout as the plugin page (created once).
     * On update from a version without the tasks card, that card is added once at the bottom
     * (the layout version is kept in the GLPI configuration, context "plugin:hourbank").
     */
    public static function install(): void
    {
        global $DB;
        $table = 'glpi_dashboards_dashboards';
        if (!$DB->tableExists($table)) {
            return;
        }
        // 0.24.1: our cards created before had no "color" option: the GLPI "Edit card" form needs it
        foreach ($DB->request(['FROM' => 'glpi_dashboards_items', 'WHERE' => ['card_id' => ['LIKE', self::PREFIX . '%']]]) as $row) {
            $options = json_decode((string) $row['card_options'], true);
            if (is_array($options) && !isset($options['color'])) {
                $DB->update('glpi_dashboards_items', ['card_options' => json_encode($options + ['color' => self::COLOR])], ['id' => $row['id']]);
            }
        }
        $found = $DB->request(['SELECT' => 'id', 'FROM' => $table, 'WHERE' => ['key' => self::KEY]])->current();
        if ($found) {
            $id = (int) $found['id'];
            $has = fn(string $kind): bool => $DB->request(['FROM' => 'glpi_dashboards_items', 'WHERE' => ['dashboards_dashboards_id' => $id, 'card_id' => self::PREFIX . $kind]])->count() > 0;
            $layout = (int) (\Config::getConfigurationValue(self::CONFIG, 'dashboard_layout') ?? 1);
            if ($layout < 2 && !$has('tasks')) {
                $bottom = 0;
                foreach ($DB->request(['FROM' => 'glpi_dashboards_items', 'WHERE' => ['dashboards_dashboards_id' => $id]]) as $row) {
                    $bottom = max($bottom, (int) $row['y'] + (int) $row['height']);
                }
                self::addItem($id, 'tasks', 0, $bottom, 26, 8);
            }
            if ($layout < 3 && !$has('allowance')) {
                // monthly allowance at the top left: the other cards go down one row
                $DB->update('glpi_dashboards_items', ['y' => new QueryExpression($DB->quoteName('y') . ' + 3')], ['dashboards_dashboards_id' => $id]);
                self::addItem($id, 'allowance', 0, 0, 5, 3);
            }
            \Config::setConfigurationValues(self::CONFIG, ['dashboard_layout' => self::LAYOUT_VERSION]);
            self::syncRights();
            return;
        }
        $DB->insert($table, ['key' => self::KEY, 'name' => __('Hour bank', 'hourbank'), 'context' => 'core', 'users_id' => 0]);
        $dashboard = (int) $DB->insertId();
        foreach (self::LAYOUT as [$kind, $x, $y, $w, $h]) {
            self::addItem($dashboard, $kind, $x, $y, $w, $h);
        }
        self::syncRights();
        \Config::setConfigurationValues(self::CONFIG, ['dashboard_layout' => self::LAYOUT_VERSION]);
    }

    /**
     * The "Hour bank" dashboard is shared with exactly the profiles that have the
     * "Read balance" right of the plugin (other sharings made in GLPI are kept).
     */
    public static function syncRights(): void
    {
        global $DB;
        try {
            $found = $DB->request(['SELECT' => 'id', 'FROM' => 'glpi_dashboards_dashboards', 'WHERE' => ['key' => self::KEY]])->current();
            if (!$found) {
                return;
            }
            $id = (int) $found['id'];
            $want = [];
            foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => Config::$rightname]]) as $row) {
                if (((int) $row['rights'] & READ) === READ) {
                    $want[(int) $row['profiles_id']] = true;
                }
            }
            $have = [];
            foreach ($DB->request(['FROM' => 'glpi_dashboards_rights', 'WHERE' => ['dashboards_dashboards_id' => $id, 'itemtype' => 'Profile']]) as $row) {
                $have[(int) $row['items_id']] = true;
            }
            foreach (array_diff_key($want, $have) as $profile => $unused) {
                $DB->insert('glpi_dashboards_rights', ['dashboards_dashboards_id' => $id, 'itemtype' => 'Profile', 'items_id' => $profile]);
            }
            foreach (array_diff_key($have, $want) as $profile => $unused) {
                $DB->delete('glpi_dashboards_rights', ['dashboards_dashboards_id' => $id, 'itemtype' => 'Profile', 'items_id' => $profile]);
            }
        } catch (Throwable $e) {
            // never break the profile form of GLPI
        }
    }

    /** Hooks item_add / item_update of ProfileRight and item_purge of Profile */
    public static function profileChanged($item = null): void
    {
        if ($item instanceof \ProfileRight && ($item->fields['name'] ?? '') !== Config::$rightname) {
            return;
        }
        self::syncRights();
    }

    /** Filters shown by default on the "Hour bank" dashboard (empty values = no filter yet) */
    public const DEFAULT_FILTERS = ['dates' => '', 'group_tech' => '', 'itilcategory' => ''];

    /**
     * GLPI keeps the dashboard filters per user. The first time a user opens the
     * "Hour bank" dashboard, it comes with the Date, Technician group and Category
     * filters; after that the user's own choice is kept (also if filters are removed).
     */
    public static function defaultFilters(): void
    {
        global $DB;
        try {
            $user = (int) Session::getLoginUserID();
            $found = $DB->request(['SELECT' => 'id', 'FROM' => 'glpi_dashboards_dashboards', 'WHERE' => ['key' => self::KEY]])->current();
            if ($user <= 0 || !$found || !$DB->tableExists('glpi_dashboards_filters')) {
                return;
            }
            $where = ['dashboards_dashboards_id' => (int) $found['id'], 'users_id' => $user];
            if ($DB->request(['FROM' => 'glpi_dashboards_filters', 'WHERE' => $where])->count() === 0) {
                $DB->insert('glpi_dashboards_filters', $where + ['filter' => json_encode(self::DEFAULT_FILTERS)]);
            }
        } catch (Throwable $e) {
            // never block the page
        }
    }

    private static function addItem(int $dashboard, string $kind, int $x, int $y, int $w, int $h): void
    {
        global $DB;
        $card = self::PREFIX . $kind;
        $DB->insert('glpi_dashboards_items', [
            'dashboards_dashboards_id' => $dashboard,
            'gridstack_id'             => $card . '_' . bin2hex(random_bytes(8)),
            'card_id'                  => $card,
            'x' => $x, 'y' => $y, 'width' => $w, 'height' => $h,
            'card_options'             => json_encode(self::cardOptions($kind)),
        ]);
    }

    /** Removes our cards from every dashboard and the dashboard we created. */
    /**
     * The "Hour bank" dashboard cannot be deleted from the GLPI toolbar (its trash button is
     * also hidden by js/hourbank.js): it goes away when the plugin is uninstalled.
     */
    public static function preventDelete($item): void
    {
        if ($item instanceof \CommonDBTM && ($item->fields['key'] ?? null) === self::KEY) {
            $item->input = false;
            Session::addMessageAfterRedirect(
                htmlescape(__('The "Hour bank" dashboard is removed by uninstalling the plugin. To remove a card, use the edit mode of the dashboard.', 'hourbank')),
                false,
                ERROR,
            );
        }
    }

    public static function uninstall(): void
    {
        global $DB;
        \Config::deleteConfigurationValues(self::CONFIG, ['dashboard_layout']);
        if (!$DB->tableExists('glpi_dashboards_items')) {
            return;
        }
        $DB->delete('glpi_dashboards_items', ['card_id' => ['LIKE', self::PREFIX . '%']]);
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => 'glpi_dashboards_dashboards', 'WHERE' => ['key' => self::KEY]]) as $row) {
            $DB->delete('glpi_dashboards_items', ['dashboards_dashboards_id' => $row['id']]);
            $DB->delete('glpi_dashboards_rights', ['dashboards_dashboards_id' => $row['id']]);
            if ($DB->tableExists('glpi_dashboards_filters')) {
                $DB->delete('glpi_dashboards_filters', ['dashboards_dashboards_id' => $row['id']]);
            }
            $DB->delete('glpi_dashboards_dashboards', ['id' => $row['id']]);
        }
    }
}
