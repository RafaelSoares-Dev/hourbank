<?php

/**
 * CSV export of the tasks of a month (";" separator, UTF-8 with BOM).
 *
 * @license GPL-3.0-or-later
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Hourbank\Config;
use GlpiPlugin\Hourbank\Hours;
use GlpiPlugin\Hourbank\Report;

Session::checkRight(Config::$rightname, Config::RIGHT_TASKS);

$configs = Report::visibleConfigs();
$id = (int) ($_GET['config'] ?? 0);
if (!isset($configs[$id])) {
    throw new AccessDeniedHttpException();
}
$config = new Config();
$config->getFromDB($id);
$month = Hours::monthStart($config, (string) ($_GET['month'] ?? ''))->format('Y-m');
// optional period (dashboard "Date" filter): from / to, both included
$period = Report::period($config, $_GET['from'] ?? '', $_GET['to'] ?? '');
$rows = Report::taskRows($config, $month, Report::filters($_GET), $period);
$with_text = Report::canSeeDescriptions();

// Spreadsheets run cells starting with = + - @ as formulas: neutralize them.
$cell = static function ($v): string {
    $v = str_replace(["\r\n", "\r"], "\n", (string) $v);
    if ($v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t"], true)) {
        $v = "'" . $v;
    }
    return '"' . str_replace('"', '""', $v) . '"';
};
$line = static fn(array $cols): string => implode(';', array_map($cell, $cols)) . "\r\n";

$head = [__('Ticket', 'hourbank'), __('Title', 'hourbank'), __('Task date', 'hourbank'), __('Level', 'hourbank'), __('Hours (HH:MM)', 'hourbank'), __('Minutes', 'hourbank')];
if ($with_text) {
    $head[] = __('Description', 'hourbank');
}

$out = "\xEF\xBB\xBF" . $line($head);
$total = 0;
foreach ($rows as $r) {
    $total += $r['seconds'];
    $cols = [$r['tickets_id'], $r['ticket_name'], $r['datetime'], $r['level'], Hours::hm($r['seconds']), (string) round($r['seconds'] / 60)];
    if ($with_text) {
        $cols[] = $r['description'];
    }
    $out .= $line($cols);
}
$out .= $line([__('TOTAL', 'hourbank'), '', '', '', Hours::hm($total), (string) round($total / 60)]);

$suffix = $period ? $period[0]->format('Y-m-d') . '_' . $period[1]->modify('-1 day')->format('Y-m-d') : $month;
$name = preg_replace('/[^A-Za-z0-9_-]+/', '_', $configs[$id]['contract']) . "-$suffix.csv";
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Cache-Control: no-store');
echo $out;
