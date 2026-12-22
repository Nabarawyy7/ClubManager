# Deliverable 05: Final Version

Deliverable 05 completes the remaining use cases, applies the EUI visual identity, and adds the
setup, backup and restore scripts. With it, all fifteen use cases from Deliverable 03 are implemented.

| Use case / feature | Requirements |
|---|---|
| UC-05 Define Sport Indicators | FR-33, FR-45 |
| UC-15 Record Player Statistics, with season totals | FR-34, FR-35, FR-36, NFR-23 |
| UC-13 Generate Performance Report | FR-41, FR-42, NFR-03 |
| UC-06 Manage Coaches and Staff | FR-21, FR-22 |
| EUI colour palette and logo | NFR-09 (contrast), NFR-08 (responsive menu) |
| Backup and restore scripts | NFR-11, NFR-12 |
| Generic server errors by default | NFR-14 |
| Rename a sport and edit an open match from the website | FR-09, FR-29 |
| PSR-12 code style (`backend/pint.json`) and fixed line endings (`.gitattributes`) | NFR-26 |

## UC-05 Define Sport Indicators

| Area | Change |
|---|---|
| Database | Table `sport_indicators` (sport, name, description, active, display order); name unique within a sport |
| API | `IndicatorController`: list, add, edit, deactivate, reactivate, delete |
| Rules | Admin only. Names are unique per sport, ignoring letter case. The sport can't change after creation. An indicator with recorded statistics can't be deleted (409); the screen offers deactivation instead. A deactivated indicator keeps its recorded values. |
| Frontend | New **Indicators** page (Admin menu) |

## UC-15 Record Player Statistics

| Area | Change |
|---|---|
| Database | Table `player_statistics` (match, player, indicator, value, recorded by, updated by), one row per match + player + indicator |
| Entry form | `/matches/{id}/statistics`: one row per participant, one column per indicator of the match's sport, with match totals |
| Rules | Only for Completed matches and their participants. Whole numbers 0 to 9999. Indicators of another sport are rejected. Deactivated indicators accept no new values but existing values stay editable. Clearing a cell removes the value. Saved in one transaction and logged in the change history with old and new values (NFR-13, NFR-21). |
| Link from UC-11 | After a result is saved, the match page offers **Record statistics** (UC-11 step 9 / UC-15 extension point). Correcting a result and removing a player also removes that player's statistics for the match. |
| Season totals | A season is a calendar year of match dates. Player profile: totals per indicator plus the match rows they come from. Teams page → **Season statistics**: totals per player and team totals. Totals are always summed from the saved entries (NFR-23). |
| Permissions | Recorded by the team's coach or staff with the matches module (same as results). Viewed also by the Admin and staff with the players module. |

## UC-13 Generate Performance Report

| Area | Change |
|---|---|
| API | `GET /reports` with `type` = players, teams, attendance, matches or performance, and optional sport, team, player and date range |
| Rules | Admin and coaches only; coaches get only their own teams. A team outside the chosen sport, a player outside the chosen team or sport, an end date before the start date, or a performance report without a sport or team returns 422 with a message. No data returns an empty report with a message. |
| Table and chart | The response holds the table columns and rows. The bar chart is drawn from the same rows, so both always show the same figures (FR-42). The user picks which column to chart. |
| Export | **Download CSV** (opens in Excel) and **Print** |
| Performance | Figures are computed with SQL aggregates (`GROUP BY`, `SUM`, `COUNT`) rather than in PHP loops (NFR-03) |

## UC-06 Manage Coaches and Staff

| Area | Change |
|---|---|
| Database | Table `staff_members` (name, email, phone, role, specialty, optional linked user account, active) |
| API | `StaffMemberController`: list with search and status filter, add, edit, deactivate, reactivate, delete |
| Rules | Admin manages the records. Name, email and role are required; email unique; a user account can be linked to one record only, and only Coach or Staff accounts. A record linked to an active account can't be deleted (409); deactivation is offered instead. |
| Directory (FR-22) | Shows each person's role and, for linked coach accounts, the teams they coach. Admin and staff with the new **staff** module see email and phone; staff with only the teams module see the list without contact details. |
| Frontend | New **Staff** page; new Staff module "Staff directory" on the Users screen |

## Non-functional changes

| Requirement | Change |
|---|---|
| EUI identity | Colours taken from the EUI logo: navy `#13215a`, blue `#0057c0`, teal `#0c7e76`, gold `#cf9227` (accents only). EUI logo on the sign-in page, header and browser tab. |
| NFR-09 Accessibility | Every text and background pair has a contrast ratio of at least 4.5:1; gold focus outline; table captions and labels for the statistics grid |
| NFR-08 Responsive | Below 900 px the main menu folds into a **Menu** button |
| NFR-11 / NFR-12 Backups | `scripts/windows/backup-database.bat` (keeps the 7 newest copies; can be scheduled daily) and `restore-database.bat` |
| NFR-14 Error messages | `APP_DEBUG=false` in `.env.example`, so API errors never include technical details; the frontend shows a generic message for every server error |
| Dashboard | "Recent updates" links now lead to the right page for indicators, staff records, sports, teams and statistics |

## Bugs found and fixed while testing

| Bug | Fix |
|---|---|
| Adding an indicator with an empty display order caused a server error | An empty order adds the indicator at the end |
| Teams, Availability, Indicators, Staff and Users scrolled sideways at 360 px | Hidden column headings stay inside the scrolling table |
| The keyboard focus outline of the attendance buttons was cut off | Drawn inside each button |
| Reloading after a session ended did not say why the sign-in page opened | The "session has ended" message is kept |
| Staff could open the report form by its address | The page explains who can generate reports |
| "Recent updates" entries for sports, teams and other non-player records linked to a player page that doesn't exist | Each record type now links to its own page |

## New tests

| File | Covers |
|---|---|
| `tests/Feature/StatisticsTest.php` | UC-05 and UC-15 rules, season totals, result correction |
| `tests/Feature/ReportTest.php` | UC-13 report types, figures, filters, invalid combinations, empty result, permissions |
| `tests/Feature/SportTeamTest.php`, `MatchResultTest.php` | Two added tests: renaming a sport, editing an open match |
| `tests/Feature/StaffRecordsTest.php` | UC-06 rules, account linking, delete protection, hidden contact details |

The full suite has 127 tests. The Deliverable 05 report, with 63 system test cases and their results, is in
[`docs/deliverable_05/`](deliverable_05).
