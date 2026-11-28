<?php

/**
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Hourbank;

use Log;

/**
 * Allowance of each month of a contract (table glpi_plugin_hourbank_allowances).
 *
 * The allowance of a month is the value saved for that month, else the value of the
 * last month saved before it (the next months go on with the last value), else the
 * first value saved; a configuration with no month saved uses its "monthly_minutes".
 */
final class Allowance
{
    public const TABLE = 'glpi_plugin_hourbank_allowances';

    /** Base month of the value kept on update from a version with one allowance. */
    public const BASE_MONTH = '2000-01';

    /** @var array<int, array<string, int>> */
    private static array $cache = [];

    /** @return array<string, int> minutes by month "Y-m", oldest first */
    public static function months(Config $config): array
    {
        global $DB;
        $id = (int) $config->getID();
        if ($id <= 0) {
            return [];
        }
        if (!isset(self::$cache[$id])) {
            self::$cache[$id] = [];
            if ($DB->tableExists(self::TABLE)) {
                foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['plugin_hourbank_configs_id' => $id], 'ORDER' => 'month']) as $row) {
                    self::$cache[$id][(string) $row['month']] = (int) $row['minutes'];
                }
            }
        }
        return self::$cache[$id];
    }

    /** Allowance of the month "Y-m", in minutes. */
    public static function minutes(Config $config, string $month): int
    {
        $months = self::months($config);
        if ($months === []) {
            return (int) ($config->fields['monthly_minutes'] ?? 0);
        }
        $value = reset($months);
        foreach ($months as $m => $minutes) {
            if (strcmp($m, $month) > 0) {
                break;
            }
            $value = $minutes;
        }
        return $value;
    }

    /**
     * Saves the value of each month shown on the form (what is seen is what is saved)
     * and writes the changed months in the history of the configuration.
     *
     * @param array<string, int> $values minutes by month "Y-m"
     */
    public static function save(Config $config, array $values): void
    {
        global $DB;
        $id = (int) $config->getID();
        if ($id <= 0 || $values === []) {
            return;
        }
        ksort($values);
        $before = [];
        foreach (array_keys($values) as $month) {
            $before[$month] = self::minutes($config, $month);
        }
        foreach ($values as $month => $minutes) {
            $DB->updateOrInsert(self::TABLE, ['minutes' => $minutes], ['plugin_hourbank_configs_id' => $id, 'month' => $month]);
            if ($before[$month] !== $minutes) {
                Log::history($id, Config::class, [0, '', sprintf(
                    __('Allowance of %1$s: %2$s → %3$s', 'hourbank'),
                    $month,
                    Hours::hm($before[$month] * 60),
                    Hours::hm($minutes * 60),
                )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
            }
        }
        unset(self::$cache[$id]);
    }

    /**
     * Months shown on the form: years around the current one, with the value of each month.
     *
     * @return array<int, array<string, string>> year => ["Y-m" => "HH:MM"]
     */
    public static function grid(Config $config, int $current_year): array
    {
        $years = [];
        for ($y = $current_year - 1; $y <= $current_year + 1; $y++) {
            for ($m = 1; $m <= 12; $m++) {
                $month = sprintf('%04d-%02d', $y, $m);
                $years[$y][$month] = Hours::hm(self::minutes($config, $month) * 60);
            }
        }
        return $years;
    }

    /** First save of a configuration of an older version: its single value is kept for every month. */
    public static function install(): void
    {
        global $DB;
        foreach ($DB->request(['FROM' => Config::getTable()]) as $row) {
            if (!$DB->request(['FROM' => self::TABLE, 'WHERE' => ['plugin_hourbank_configs_id' => $row['id']], 'LIMIT' => 1])->count()) {
                $DB->insert(self::TABLE, ['plugin_hourbank_configs_id' => $row['id'], 'month' => self::BASE_MONTH, 'minutes' => (int) $row['monthly_minutes']]);
            }
        }
    }

    public static function purge(int $configs_id): void
    {
        global $DB;
        $DB->delete(self::TABLE, ['plugin_hourbank_configs_id' => $configs_id]);
        unset(self::$cache[$configs_id]);
    }
}
