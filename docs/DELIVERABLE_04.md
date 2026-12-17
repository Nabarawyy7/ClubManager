# Deliverable 04 — Architecture, Design, Implementation

## Diagrams

| Diagram | Image | Editable source |
|---|---|---|
| Software architecture | [`diagrams/architecture.png`](diagrams/architecture.png) | [`diagrams/architecture.dot`](diagrams/architecture.dot) |
| Entity Relationship Diagram | [`diagrams/erd.png`](diagrams/erd.png) | [`diagrams/erd.dot`](diagrams/erd.dot) |
| Class diagram | [`diagrams/class-diagram.png`](diagrams/class-diagram.png) | [`diagrams/class-diagram.dot`](diagrams/class-diagram.dot) |

**Enterprise Architect:** [`diagrams/ClubManager_EA.xml`](diagrams/ClubManager_EA.xml) holds all three models and diagrams
for EA (XMI 2.1). In EA: select a package in the Project Browser → *Publish* ribbon → *Import XML* (older versions:
*Project → Import/Export → Import Package from XMI*) → choose the file → *Import*.

The PNG diagrams are written in Graphviz. After editing a `.dot` file, re-render it with
`dot -Tpng -Gdpi=140 erd.dot -o erd.png` (Graphviz: https://graphviz.org/download/).

![Architecture](diagrams/architecture.png)

![ERD](diagrams/erd.png)

![Class diagram](diagrams/class-diagram.png)

## What changed since Deliverable 03

Deliverable 04 adds five features and fixes one bug. Each row below gives the requirement it implements.

| Use case / feature | Requirements |
|---|---|
| UC-08 Schedule Training Session and UC-09 Record Attendance | FR-23 to FR-27 |
| UC-03 Manage Accounts and Roles | FR-03, FR-04, NFR-16, NFR-17 |
| UC-12 Update Player Availability | FR-37, FR-39 |
| Club general information | FR-07 |
| Editing team details from the Teams screen | FR-12 |
| Bug fix: teams with training sessions | FR-12, FR-14, FR-45 |

### Training sessions and attendance (UC-08, UC-09)

| Area | Change | Requirements |
|---|---|---|
| Database | New tables `training_sessions` and `attendances` (migration `2026_12_11_000001_create_training_tables.php`) | FR-23, FR-25, NFR-22 |
| API | `TrainingController`: list, create, show, edit, cancel, record attendance, team attendance % | FR-23 – FR-27 |
| Scheduling rules | Team, date, times required; end after start; overlapping sessions of a team rejected and the clashing session named | FR-23 |
| Edit / cancel | A session with attendance can't be moved; cancelling it needs confirmation and keeps the attendance | FR-24 |
| Attendance | Present / Absent / Late / Excused; only current team players; not for future or cancelled sessions; Injured/Unavailable flagged but allowed | FR-25 |
| Corrections | Logged with user, time, old and new status | FR-26, NFR-21 |
| Attendance % | (Present + Late) ÷ sessions recorded, per player (profile) and per team (Training page) — `AttendanceStats` | FR-27 |
| Permissions | New Staff module `training`; coaches limited to their own teams (`Access::canScheduleTraining`, `canRecordAttendance`) | FR-04, FR-06 |
| Frontend | New Training menu, `TrainingPage` and `TrainingDetailPage` (attendance grid with "Mark everyone") | UC-08, UC-09 |
| Dashboard / profile | Upcoming training on the dashboard; attendance % and history on player profiles | FR-27, FR-40 |
| Seed data | Training sessions for all four teams; two past Football U17 sessions with attendance | — |
| Tests | `tests/Feature/TrainingAttendanceTest.php`: 18 tests | NFR-27 |

### Accounts and roles (UC-03)

Until Deliverable 03, accounts could only be created by the seeder. The Admin now manages them on a new **Users** screen.

| Area | Change | Requirements |
|---|---|---|
| API | `UserController`: list with search and filters by role and status, create, edit, deactivate, reactivate, unlock | FR-03, FR-04 |
| Create / edit | Name, email (unique, stored in lower case), initial password, role; Staff get module checkboxes (players, teams, matches, training). Modules are ignored for Admin and Coach. | FR-03, FR-04 |
| Password rule | At least 8 characters with letters and numbers; stored only as a bcrypt hash. A new password set by the Admin signs the user out of their other sessions. | NFR-16 |
| Last Admin | The only active Admin can't lose the Admin role, and an Admin can't deactivate their own account, so the club always keeps an Admin | FR-04 |
| Coach role | A coach who still coaches teams can't change role until removed from those teams | FR-13 |
| Deactivate | The user is signed out at once and can't sign in; their records are kept. Reactivate restores access. | FR-03 |
| Unlock | The Admin can lift the 15-minute lock after 5 failed sign-ins | NFR-17 |
| History | Every account change is logged without the password | NFR-21 |

### Player availability (UC-12)

| Area | Change | Requirements |
|---|---|---|
| Database | New player columns `availability_note`, `expected_return_date`, `availability_updated_at` | FR-37 |
| Update | `PUT /players/{id}/availability` from the player profile or the new **Availability** screen. Status is required; the return date can't be before today. Setting Available clears the note and date. | FR-37 |
| Who can update | Admin, Coach of the player's team, Staff with the players module. Coaches can now do this even though they can't edit other profile fields. | FR-37, FR-06 |
| Note | Administrative only; the form says so and the system gives no medical advice | FR-37 |
| Unavailable list | Injured, Suspended and Unavailable players, filterable by sport, team and status, with counts. Return dates that have passed are flagged **Review**. Coaches see only their teams. | FR-39, FR-06 |

### Club information (FR-07) and team editing (FR-12)

| Area | Change | Requirements |
|---|---|---|
| Database | New table `clubs`: name, address, phone, email, website, founding year | FR-07 |
| Club screen | Everyone can view it; only the Admin edits it. Name required; phone, email, website and founding year are format-checked. The club name appears in the top bar. | FR-07 |
| Team editing | The Teams screen now has **Edit** for the Admin and Staff with the teams module (the API already supported it) | FR-12 |
| Bug fix | A team with training sessions but no players or matches could have its sport changed, and deleting it failed with a server error. Training sessions now count as team history: the sport is locked and the team can only be deactivated. | FR-12, FR-14, FR-45 |
| Dashboard | "Recent updates" entries for accounts and club changes now open the right screen | FR-40 |

### Tests

35 new feature tests, **99 in total**: `UserManagementTest` (15), `AvailabilityTest` (12) and `ClubTeamEditTest` (8).

### Left for Deliverable 05

UC-05 / UC-15 sport indicators and player statistics (FR-33 to FR-36), UC-13 reports with table and chart (FR-41, FR-42), UC-06 coach and staff records (FR-21, FR-22), and the performance and coverage measurements (NFR-01 to NFR-04, NFR-27).

## Run the new version

```bash
git pull
cd backend
php artisan migrate:fresh --seed   # new tables and demo data (resets demo data)
php artisan test                    # 99 tests
php artisan serve
# second terminal
cd frontend && npm run dev
```

Sign in as `coach@club.test` / `Password123` and open **Training** or **Availability**.
Sign in as `admin@club.test` to try **Users** and **Club**.
