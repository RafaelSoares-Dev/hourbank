# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Dashboard night mode (moon button of the GLPI dashboard): the plugin cards now turn dark with light text instead of staying white.
- The "Hour bank" dashboard can no longer be deleted from the dashboard toolbar (button hidden, and refused by the server): it is removed by uninstalling the plugin.
- Dashboard cards: the background color chosen in "Edit card" is applied (text color adapted for contrast), and the cards have a visible edge on any page background.
- The value shown on the selected bar of the 12 months chart is now the committed hours (used + reserve), the whole height of the bar; the tooltip also shows the reserve and the committed hours.
- An empty hours field (e.g. daily reserve left blank) was refused as an invalid value; it now means 0:00 (daily reserve off).
- PHP warning "Undefined array key color" when editing one of the plugin cards in a GLPI dashboard (debug mode): the cards now have the options GLPI expects; the update fixes the cards already created.
- After the install, users already logged in had to log out and in again to see the menu and the dashboard cards: the plugin right is now loaded into the open sessions.
- Install failed on PHP 8.2 to 8.4 with "define the same property ($rightname)": the property is now declared in a parent class that follows the running GLPI, not in a trait.

### Added

- Warning on the contract tab for holidays of the calendar that GLPI does not count as expected (recurring holiday ending before it starts, or a long one-time holiday).
- Setup guide (docs/GUIDE.md, docs/GUIA.md).
- Limit alert by e-mail: GLPI notification "Hour bank: alert limit reached" (editable template) sent to the users, groups and other e-mail addresses chosen on the contract.

## [0.22.0] - 2026-11-28

First public release.

### Added

- "Hour bank" tab on GLPI contracts:
  - allowance of each month;
  - sub-entities;
  - working days from a GLPI calendar plus extra working days;
  - daily reserve;
  - limit alert.
- Live calculation from the ticket tasks (no copy of data): used hours, reserve, committed, free balance or overage.
- Ready "Hour bank" GLPI dashboard with 10 cards and the Date, Technician group and Category filters.
- Detailed report: month status, 12 months history (chart or table), categories, levels, task list and CSV export.
- Limit alert of the current month: the GLPI automatic action `hourbankAlert` opens a ticket once a month and is armed again when the balance goes back above the limit.
- Profile rights: read balance, see tasks, see task descriptions, configure.
- Translations: en, pt_BR, pt_PT, es_ES, fr_FR, de_DE, it_IT.
