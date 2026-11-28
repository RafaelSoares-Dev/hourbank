# Hour Bank for GLPI

Monthly hour allowance per GLPI contract, consumed **automatically by the ticket tasks already recorded in GLPI**: no extra input, no voucher to fill in.

## Features

- **"Hour bank" tab on each GLPI contract**
  - Allowance of each month (the same value for the whole year or a different value per month).
  - Option to count the tickets of sub-entities.
  - Working days from a GLPI calendar (with its holidays), plus extra working days of the contract.
  - Optional daily reserve for a recurring task (e.g. a daily checklist).
  - Limit alert.
- **Used time:** the sum of the duration of the ticket tasks, by task date, in the GLPI time zone. Private tasks count; tickets in the trash do not.
- **Daily reserve:** hours kept aside for each working day of the current month that does not have its recurring task yet. The task is recognized by ticket category or by title prefix.
- **"Hour bank" dashboard** (GLPI dashboard, ready to use, with the Date, Technician group and Category filters). It has these cards:
  - monthly allowance, used hours, reserve, committed, free balance or overage;
  - allowance distribution;
  - last 12 months;
  - hours by category and by level (technician group);
  - tasks, with filters and CSV export.
- **Detailed report** (Management > Hour bank):
  - month navigation and month status (within the allowance / near the limit / over the allowance);
  - history as a chart or a table;
  - task list with search, sorting, descriptions and CSV export.
- **Limit alert** (GLPI automatic action `hourbankAlert`, every hour)
  - When the free balance of the current month reaches the limit, a ticket is opened once a month with the chosen category, requester and assigned group.
  - It is armed again when the balance goes back above the limit.
- **Profile rights:**
  - Read balance;
  - See tasks;
  - See task descriptions (private tasks also need the GLPI right to see private tasks);
  - Configure.

  Visibility follows the entities of the contract.
- All changes of the settings are recorded in the GLPI history.
- **Translations:** English, Portuguese (Brazil and Portugal), Spanish, French, German and Italian. The plugin follows each user's GLPI language.

## Requirements

- GLPI 11.0 or 12.0 (tested on 11.0.7, 11.0.13 and 12.0.2)
- PHP 8.2 or later

## Setup guide

Step by step, from the install to the first correct balance (profiles, calendar and holidays, contract, alert, dashboard, quick check): [docs/GUIDE.md](docs/GUIDE.md). In Portuguese: [docs/GUIA.md](docs/GUIA.md).

## Installation

1. Download the archive of the latest release.
2. Extract it in the `plugins` (or `marketplace`) folder of GLPI. The folder must be named `hourbank`.
3. In GLPI, go to Setup > Plugins, then install and enable "Hour Bank".
4. Open a contract, go to the "Hour bank" tab and set the allowance.

Uninstalling removes the plugin tables, rights, settings, dashboard cards and the automatic action.

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
