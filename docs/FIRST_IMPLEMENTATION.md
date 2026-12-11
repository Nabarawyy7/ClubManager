# 6. First Implementation

This version implements the three core use cases described in detail in the requirements document
(UC-01 Log In, UC-07 Register and Manage Players, UC-11 Record Match Result) as complete flows. Each runs
from the React screen through the Laravel API to the MySQL database and back, following the sequence diagrams.
The sports, teams, match-scheduling and dashboard features these flows depend on are also implemented.

Run instructions are in the [README](../README.md).

## 6.1 Use cases that work

| Use case | Status | What works | Requirements covered |
|---|---|---|---|
| **UC-01 Log In** | Complete | Sign in with email and password; required-field and email-format checks (A1); generic "Invalid email or password" for wrong credentials (E1) and deactivated accounts (E3); account locked for 15 minutes after 5 failed attempts in a row (E2); sign out; session ends after 30 minutes without activity | FR-01, FR-02, FR-05, NFR-16, NFR-17, NFR-18 |
| **UC-02 View Dashboard** | Partial | Counts of sports, teams and players; upcoming matches; played matches still waiting for a result; recent changes. All scoped by role. Upcoming training is a placeholder. | FR-40 |
| **UC-04 Manage Sports and Teams** | Mostly complete | Add, deactivate, reactivate and delete sports; delete is refused when teams exist and deactivation is offered instead. Create teams (unique name within sport and category), filter by sport, assign and remove coaches, deactivate and delete teams (refused when players or matches exist). | FR-08 – FR-15, FR-45 |
| **UC-07 Register and Manage Players** | Complete | List with search by name or ID and filters by sport, team, availability and archived (A1); register with team list limited to the chosen sport (steps 3–8); edit (A2); transfer to another team of the same sport (A3, E4); archive with confirmation (A4); profile with details, matches played and change history. All validation errors E1–E3. | FR-16 – FR-20, FR-43, FR-44, NFR-21 |
| **UC-10 Schedule Match** | Mostly complete | Schedule (team must belong to the sport; no two matches for a team at the same date and time); postpone (new date required); cancel (not allowed once Completed); list with filters by sport, team, status and date range | FR-28, FR-29, FR-31 |
| **UC-11 Record Match Result** | Complete (without UC-15) | Enter both scores and tick the players who took part from the team roster; blocked for future and cancelled matches (E1); scores must be whole numbers ≥ 0 (E2); only registered, non-archived players of the team accepted (E3); warning and confirmation for players who are not Available (A3, FR-38); correct a completed result (A2). Result and participants are saved in one transaction. | FR-30, FR-32, FR-38, NFR-13, NFR-21 |

### Access control in this version

| Role | Can do |
|---|---|
| Admin | Everything except entering results (the SRS gives that to Coach and Staff, FR-30) |
| Coach | Sees only their assigned teams, those teams' players and matches; schedules matches and records results for them. Cannot register players (403). |
| Staff | Only the modules the Admin enabled: `players`, `teams`, `matches`. Without a module the API returns 403. |

Every protected endpoint checks the role on the server (FR-05), so changing the frontend can't bypass it.

## 6.2 What is not complete yet

| Item | Status | Planned for |
|---|---|---|
| UC-03 Manage Accounts and Roles (FR-03, FR-04) | No screens. Accounts and Staff modules come from the seeder; the database fields and rules are in place. | Next iteration |
| FR-07 Club general information | Not started | Next iteration |
| UC-05 Define Sport Indicators (FR-33) | Not started | Next iteration |
| UC-06 Coach and staff records (FR-21, FR-22) | Only coach assignment to teams (FR-13) works | Next iteration |
| UC-08 Schedule Training, UC-09 Record Attendance (FR-23 – FR-27) | **Done in Deliverable 04** — see `DELIVERABLE_04.md` | Deliverable 04 |
| UC-12 Update Player Availability (FR-37, FR-39) | Availability is set in the player form; the separate screen with note, return date and unavailable list isn't built | Next iteration |
| UC-15 Record Player Statistics (FR-34 – FR-36) | Not started. After saving a result the system says statistics are coming instead of offering the form. | Next iteration |
| UC-13 Reports (FR-41, FR-42) | Not started | Final iteration |
| Editing team details from the UI | The API supports it (FR-12); the Teams screen only creates, deactivates and deletes | Next iteration |
| NFR-11/12 backups, NFR-15 HTTPS | Deployment tasks; the app runs on local HTTP for the demo | Deployment |
| NFR-01–04 performance, NFR-27 coverage % | Not measured yet | Testing phase |

## 6.3 How to run and demonstrate

Start both servers as described in the README (`php artisan migrate --seed`, `php artisan serve`, `npm run dev`),
then open http://localhost:5173. Password for every account: `Password123`.

### Demo 1 — UC-01 Log In (about 2 minutes)

1. Click **Sign in** with both fields empty → the field messages appear (A1).
2. Sign in as `coach@club.test` with a wrong password → "Invalid email or password" (E1).
3. Sign in as `inactive@club.test` / `Password123` → the same generic message (E3).
4. *(Optional)* Enter a wrong password for `coach2@club.test` five times → the account-locked message (E2).
5. Sign in as `admin@club.test` → the dashboard opens with club-wide counts.
6. Click **Sign out** → you return to the sign-in page. Pressing the browser Back button doesn't show data.

### Demo 2 — UC-07 Register and Manage Players (about 4 minutes)

Signed in as `admin@club.test` (or `staff@club.test`):

1. **Players** → type `FB` in the search box, then filter Availability = Injured (A1).
2. **Add player** → choose Sport = Basketball; the Team list now shows only basketball teams (step 5).
3. Try invalid data: Player ID `FB-001` (already used, E2) and a date of birth in the future (E1) → per-field messages, nothing saved.
4. Correct the form and save → the new profile opens with a confirmation (step 8).
5. **Edit** → change the position and save. "Change history" shows who changed what and when (A2, NFR-21).
6. Open a football player → **Transfer** → only football teams are offered. Pick Football First Team (A3).
7. **Archive** → confirm → the player disappears from the default list and appears under Show: Archived (A4).
8. Sign in as `coach@club.test` → Players lists only his teams' players and there is no Add button (FR-06).

### Demo 3 — UC-11 Record Match Result (about 4 minutes)

Signed in as `coach@club.test`:

1. The dashboard lists **Football U17 vs Al Ahly U17** under "Waiting for a result". Open it (steps 1–3).
2. Open **Pyramids U17** (in the future) from Matches → result entry is blocked with a message (E1).
3. Back to Al Ahly U17: enter `-1` as a score → "Scores must be whole numbers (0 or more)" (E2).
4. Enter 3 – 1, tick five players including **Mohamed Tarek (Injured)**, then **Save result** → the warning
   dialog lists him. Confirm (A3, FR-38).
5. The match is now **Completed** with the score, participants and who recorded it (step 8). The confirmation
   says statistics come in the next iteration (step 9 / UC-15).
6. **Correct result** → change to 3 – 2 and save (A2). The change appears on the dashboard under Recent updates.
7. Try **Cancel match** on a completed match → there is no cancel button, and the API refuses it (FR-29).
8. Sign in as `coach2@club.test` → the Football matches are not listed at all (FR-31, FR-06).

### Automated tests

`cd backend && php artisan test` runs the PHPUnit feature tests (46 at this deliverable, 64 after Deliverable 04) against an in-memory database:

- `AuthTest`: sign-in, generic errors, deactivated account, 5-attempt lockout and unlock after 15 minutes, 401 on every protected list, sign-out, 30-minute idle expiry
- `PlayerTest`: required fields, unique player ID, future birth date, team/sport mismatch, edit audit trail, same-sport transfer, cross-sport transfer rejected, archive, search and filters, coach scoping, permission checks
- `MatchResultTest`: scheduling, double-booking, team/sport mismatch, coach scoping, recording a result, match-day entry, future-match block, score validation, non-team and archived participants, unavailable-player confirmation, result correction, completed match can't be cancelled, postponing needs a date, cancelled match can't get a result
- `SportTeamTest`: unique sport, admin-only, delete-versus-deactivate, unique team name, team with players can't be deleted, sport can't change once players exist, coach assignment rules, coach scoping, dashboard counts
