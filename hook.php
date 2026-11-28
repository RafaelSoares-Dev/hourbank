<?php

/**
 * Hour Bank - install / uninstall.
 *
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Hourbank\Alert;
use GlpiPlugin\Hourbank\Allowance;
use GlpiPlugin\Hourbank\Config;
use GlpiPlugin\Hourbank\Dashboard;
use GlpiPlugin\Hourbank\NotificationTargetConfig;

function plugin_hourbank_install(): bool
{
    global $DB;

    $charset   = DBConnection::getDefaultCharset();
    $collation = DBConnection::getDefaultCollation();
    $sign      = DBConnection::getDefaultPrimaryKeySignOption();

    // One configuration per GLPI contract (history = audit trail).
    $table = Config::getTable();
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `$table` (
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `contracts_id` int {$sign} NOT NULL DEFAULT '0',
            `is_active` tinyint NOT NULL DEFAULT '1',
            `monthly_minutes` int NOT NULL DEFAULT '0',
            `include_subentities` tinyint NOT NULL DEFAULT '0',
            `calendars_id` int {$sign} NOT NULL DEFAULT '0',
            `daily_reserve_minutes` int NOT NULL DEFAULT '0',
            `reserve_itilcategories_id` int {$sign} NOT NULL DEFAULT '0',
            `reserve_title_prefix` varchar(100) NOT NULL DEFAULT '',
            `alert_threshold_minutes` int NOT NULL DEFAULT '1200',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `contracts_id` (`contracts_id`),
            KEY `calendars_id` (`calendars_id`),
            KEY `reserve_itilcategories_id` (`reserve_itilcategories_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // 0.5.0: working days come only from the GLPI calendar (typed values removed).
    if ($DB->tableExists('glpi_plugin_hourbank_workdays')) {
        $DB->dropTable('glpi_plugin_hourbank_workdays');
    }
    $DB->delete(Log::getTable(), ['itemtype' => 'GlpiPlugin\Hourbank\Workday']);

    // 0.4.0: who receives the limit alert (e-mail) and the ticket opened for it.
    $migration = new Migration(PLUGIN_HOURBANK_VERSION);
    $table = Config::getTable();
    $migration->addField($table, 'alert_by_email', 'bool', ['value' => 1, 'after' => 'alert_threshold_minutes']);
    $migration->addField($table, 'alert_users', 'text', ['after' => 'alert_by_email']);
    $migration->addField($table, 'alert_groups', 'text', ['after' => 'alert_users']);
    $migration->addField($table, 'alert_emails', 'text', ['after' => 'alert_groups']);
    $migration->addField($table, 'alert_by_ticket', 'bool', ['value' => 0, 'after' => 'alert_emails']);
    $migration->addField($table, 'alert_ticket_itilcategories_id', 'fkey', ['after' => 'alert_by_ticket']);
    $migration->addField($table, 'alert_ticket_users_id_requester', 'fkey', ['after' => 'alert_ticket_itilcategories_id']);
    $migration->addField($table, 'alert_ticket_groups_id_assign', 'fkey', ['after' => 'alert_ticket_users_id_requester']);
    // 0.6.0: extra working days of the contract (dates outside the calendar, e.g. a worked Saturday).
    $migration->addField($table, 'extra_workdays', 'text', ['after' => 'calendars_id']);
    // 0.8.0: the time zone is the one of GLPI (no plugin setting).
    $migration->dropField($table, 'timezone');
    $migration->addKey($table, 'alert_ticket_itilcategories_id');
    $migration->addKey($table, 'alert_ticket_users_id_requester');
    $migration->addKey($table, 'alert_ticket_groups_id_assign');
    $migration->executeMigration();

    // 0.20.0: allowance of each month (a contract may change its allowance during the year)
    if (!$DB->tableExists(Allowance::TABLE)) {
        $DB->doQuery("CREATE TABLE `" . Allowance::TABLE . "` (
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `plugin_hourbank_configs_id` int {$sign} NOT NULL DEFAULT '0',
            `month` char(7) NOT NULL DEFAULT '',
            `minutes` int NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            UNIQUE KEY `config_month` (`plugin_hourbank_configs_id`, `month`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }
    Allowance::install();

    // 0.21.0: limit alert of the current month (state per contract and month) + automatic action
    if (!$DB->tableExists(Alert::TABLE)) {
        $DB->doQuery("CREATE TABLE `" . Alert::TABLE . "` (
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `plugin_hourbank_configs_id` int {$sign} NOT NULL DEFAULT '0',
            `month` char(7) NOT NULL DEFAULT '',
            `is_alerted` tinyint NOT NULL DEFAULT '0',
            `tickets_id` int {$sign} NOT NULL DEFAULT '0',
            `date_alert` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `config_month` (`plugin_hourbank_configs_id`, `month`),
            KEY `tickets_id` (`tickets_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }
    $migration = new Migration(PLUGIN_HOURBANK_VERSION);
    $migration->addField(Alert::TABLE, 'is_mailed', 'bool', ['after' => 'is_alerted']);
    $migration->executeMigration();
    Alert::install();
    // 0.23.0: e-mail of the limit alert (GLPI notification + template, created once)
    NotificationTargetConfig::install();

    // Profile right: new right, full access for profiles that can update the GLPI setup.
    $right = Config::$rightname;
    $full = READ | UPDATE | Config::RIGHT_TASKS | Config::RIGHT_DESCRIPTIONS;
    if (!$DB->request(['FROM' => ProfileRight::getTable(), 'WHERE' => ['name' => $right], 'LIMIT' => 1])->count()) {
        ProfileRight::addProfileRights([$right]);
        foreach ($DB->request(['FROM' => ProfileRight::getTable(), 'WHERE' => ['name' => 'config']]) as $row) {
            if (((int) $row['rights'] & UPDATE) === UPDATE) {
                $DB->update(
                    ProfileRight::getTable(),
                    ['rights' => $full],
                    ['profiles_id' => $row['profiles_id'], 'name' => $right],
                );
            }
        }
    } else {
        // 0.2.0: the old full access (Read + Update) also gets the task rights.
        $DB->update(ProfileRight::getTable(), ['rights' => $full], ['name' => $right, 'rights' => READ | UPDATE]);
    }

    // 0.13.0: ready dashboard "Hour bank" (created once; uninstall removes it)
    // 0.14.0: tasks card (added once to the dashboard created by an older version)
    Dashboard::install();

    return true;
}

function plugin_hourbank_uninstall(): bool
{
    global $DB;

    // our cards leave every dashboard first, so GLPI never shows a card of a removed plugin
    Dashboard::uninstall();
    Alert::uninstall();
    NotificationTargetConfig::uninstall();

    foreach ([Config::getTable(), Allowance::TABLE, Alert::TABLE, 'glpi_plugin_hourbank_workdays'] as $table) {
        if ($DB->tableExists($table)) {
            $DB->dropTable($table);
        }
    }
    ProfileRight::deleteProfileRights([Config::$rightname]);
    foreach ([Config::class, 'GlpiPlugin\Hourbank\Workday'] as $itemtype) {
        $DB->delete(Log::getTable(), ['itemtype' => $itemtype]);
        $DB->delete(DisplayPreference::getTable(), ['itemtype' => $itemtype]);
    }

    return true;
}
