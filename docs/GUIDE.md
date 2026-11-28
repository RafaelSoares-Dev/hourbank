# Setup guide — Hour Bank for GLPI

This guide takes you from the installed plugin to the first correct balance. It takes about 15 minutes.
A Portuguese version is in [GUIA.md](GUIA.md).

## 1. Before installing

- GLPI 11.0 or 12.0, PHP 8.2 or later.
- Back up the GLPI database and files folder.
- Extract the archive in the GLPI `plugins` (or `marketplace`) folder. The folder must be named `hourbank` and be owned by the same web server user as the other plugins (e.g. `www-data`).
- In Setup > Plugins, click Install, then Enable. You can also use the command line:
  ```
  php bin/console plugin:install hourbank --username=YOUR_LOGIN
  php bin/console plugin:activate hourbank
  ```

When it is installed, the plugin:

- gives every plugin right to the Super-Admin profile;
- creates the "Hour bank" dashboard, the `hourbankAlert` automatic action and the "Hour bank: alert limit reached" notification.

Nothing is sent or opened until a contract is configured.

## 2. Who sees what (profiles)

In Administration > Profiles > (profile) > **Hour bank** tab:

| Right | For |
|---|---|
| Read balance | Client managers and technicians. Opens Management > Hour bank and the dashboard. |
| See tasks | Who can see the task list and export CSV. |
| See task descriptions | Who can read the task text. Private tasks also need the GLPI right to see private tasks. |
| Configure | Who edits the Hour bank tab of the contracts. |

Users who were logged in when a right was given must log out and in again. This is true for any GLPI right.

Users only see the contracts of their entities, like any GLPI object.

## 3. Calendar and holidays (the most common source of differences)

Working days come from a **GLPI calendar**. They are used by the daily reserve. Without a calendar, Monday to Friday is used.

1. In Setup > Dropdowns > **Close times** (holidays), add the holidays.
   - **Start and End are the first and the last day off.** For a one-day holiday, **End = Start**.
   - Check **Recurrent** for fixed-date holidays so they apply every year. The year typed does not matter.
   - **Wrong:** a holiday with Start 2024-11-02 and End 2100-01-01. GLPI never counts it.
   - **Right:** Start 2024-11-02, End 2024-11-02, Recurrent checked.
   - Movable holidays (e.g. Easter-based ones) change every year: add them each year, not recurrent.
2. In Setup > Dropdowns > **Calendars**, open the calendar, go to the **Close times** tab and link the holidays.
3. On the contract, in the **Hour bank** tab, choose the calendar. Below it, **"Working days in MM/YYYY: N"** is shown: check it against the month.
4. If a holiday of the calendar is typed in a way GLPI does not count, the tab shows a yellow warning with its name.

**Extra working days:** use them for days the calendar does not count but the team works for the contract, such as a worked Saturday. Days off go to the calendar as holidays.

## 4. Contract settings

Open the contract in Management > Contracts and go to the **Hour bank** tab.

1. **Allowance of each month:** type it as HH:MM, e.g. 190:00.
   - To use the same value for the whole year, use **Apply to the 12 months**.
   - A month without a value uses the previous month.
   - Changing one month does not change the others.
2. **Count tickets of sub-entities:** check it when the child entities consume the same contract.
3. **Daily reserve (optional):** hours kept aside for each working day of the current month that does not have its recurring task yet (e.g. a daily checklist). A day is done when there is a task in a ticket of the chosen **category**, or whose **title starts with** the given text. A value of 0:00 turns it off.
4. **Limit alert:** it is triggered when the free balance reaches the given value.

Used time is the sum of the duration of the ticket tasks of the contract entity, by task date. Private tasks count; tickets in the trash do not.

The calculation is:

- Committed = used + reserve.
- Free balance = allowance − committed. When it is negative, it becomes **Overage**.

## 5. Limit alert

The alert applies only to the **current month**. It is checked every hour by the `hourbankAlert` automatic action (Setup > Automatic actions) and fires once a month. It is armed again when the balance goes back above the limit.

- **Open a ticket:** opens a ticket with the chosen category, requester and group. The title is "Hour bank alert - Contract - MM/YYYY" and the text has a table with the numbers.
- **Send e-mail:** uses the GLPI notifications.
  - E-mail notifications must be enabled in Setup > Notifications, with the mail server configured.
  - The text can be changed in Setup > Notifications > Notification templates > "Hour bank: alert limit reached".
  - GLPI sends the queue with its `queuednotification` automatic action.
- **To test it right away:** Setup > Automatic actions > hourbankAlert > **Execute**. The contract tab shows the alert of the month: date, whether it was sent by e-mail, and the ticket number.

## 6. Dashboard and report

- **Management > Hour bank** opens the GLPI dashboard with the cards. The **Detailed report** button opens the report, with previous months, categories, levels, and the task list with CSV.
- **Dashboard filters:**
  - **Date:** the consumption cards (used, categories, levels, tasks) follow the exact period. The month situation cards (allowance, balance, reserve, committed, distribution) show the whole month where the period ends, because the allowance is monthly.
  - **Technician group** (= level) and **Category** filter the consumption cards.
- **Colors:** green = within the allowance; yellow = near the limit (current month); red = over the allowance.
- The cards can be added to any GLPI dashboard: dashboard edit button > Add a card > "Hour bank" group.

## 7. Quick check

| Symptom | Likely cause |
|---|---|
| Reserve or balance not as expected | Working days of the month: check "Working days in MM/YYYY" and the holidays (section 3). |
| Menu or cards "no right" | Profile without "Read balance", or a session opened before the right was given (log out and in). |
| "N contracts in the active entities" on the dashboard | Select a single entity in the GLPI entity selector. |
| Alert e-mail not received | GLPI notifications off, mail server, or the `queuednotification` action stopped. |
| Red "total: ms" texts on the cards | GLPI debug mode on for the user; not from the plugin. |

Disabling the plugin (Setup > Plugins) brings GLPI back to normal at once. Uninstalling removes everything the plugin created.
