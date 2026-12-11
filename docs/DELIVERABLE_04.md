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

Two complete use cases were added: **UC-08 Schedule Training Session** and **UC-09 Record Attendance** (FR-23 to FR-27).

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
| Tests | `tests/Feature/TrainingAttendanceTest.php`: 18 tests (64 in total) | NFR-27 |

## Run the new version

```bash
git pull
cd backend
php artisan migrate:fresh --seed   # new tables + demo training data (resets demo data)
php artisan test                    # 64 tests
php artisan serve
# second terminal
cd frontend && npm run dev
```

Sign in as `coach@club.test` / `Password123` and open **Training**.
