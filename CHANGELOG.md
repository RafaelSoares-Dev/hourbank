# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
