# ClubManager System

A web system for managing the sports club of Egypt University of Informatics (EUI): sports departments, teams,
players, coaches and staff, matches, training and attendance, player statistics and reports.
CSE 321 Software Engineering, EUI.

| Layer | Technology | Folder |
|---|---|---|
| Presentation | React 18 + Vite, plain CSS in the EUI colours | [`frontend/`](frontend) |
| Application | Laravel 12 REST API, Sanctum tokens | [`backend/`](backend) |
| Data | MySQL / MariaDB (XAMPP); SQLite for a quick run and for the tests | [`backend/database/`](backend/database) |

What each deliverable added: [`docs/FIRST_IMPLEMENTATION.md`](docs/FIRST_IMPLEMENTATION.md) (first version),
[`docs/DELIVERABLE_04.md`](docs/DELIVERABLE_04.md) and [`docs/DELIVERABLE_05.md`](docs/DELIVERABLE_05.md) (final version).

---

## Requirements

| Tool | Version | Windows option |
|---|---|---|
| PHP | 8.4.1 or newer (the locked packages need it; XAMPP's own PHP 8.2 is too old), with `pdo_mysql` and `pdo_sqlite` | [Laravel Herd](https://herd.laravel.com/windows) (includes PHP and Composer) |
| Composer | 2 | included in Herd |
| Node.js and npm | 18 or newer | [nodejs.org](https://nodejs.org) or Herd |
| MySQL or MariaDB | MySQL 5.7+ or MariaDB 10.3+ (tested with MariaDB 10.11) | [XAMPP](https://www.apachefriends.org) (only MySQL needs to run) |
| Git | any (optional) | [git-scm.com](https://git-scm.com), or download the ZIP instead |

## Get the code

```bash
git clone https://github.com/Nabarawyy7/ClubManager.git
```

Without Git: on GitHub select **Code → Download ZIP** and extract the whole ZIP before running anything.

## Quick start on Windows (XAMPP)

1. Open the XAMPP Control Panel and start **MySQL**.
2. Double-click **`scripts\windows\setup.bat`** (first time only). It installs the packages, creates `backend\.env`,
   creates the `clubmanager` database and tables, and loads the demo data. If it stops, fix the problem it reports and
   run it again: demo data that is already there is not added twice.
3. Double-click **`scripts\windows\start.bat`**. It starts the API and the website and opens
   http://localhost:5173. If the page is empty at first, wait a few seconds and refresh it.
4. Sign in with `admin@club.test` and `Password123` (see [Demo accounts](#demo-accounts)).

To stop, close the two "keep open" windows. Next time, only steps 1 and 3 are needed.

`backend\.env` uses XAMPP's default MySQL account: user `root` with an empty password. If your MySQL has a password,
put it after `DB_PASSWORD=` in `backend\.env` yourself.

Other scripts in [`scripts/windows/`](scripts/windows):

| Script | What it does |
|---|---|
| `backup-database.bat` | Saves the database to `backups\clubmanager_<date>.sql` and keeps the 7 newest copies (NFR-11). Can be scheduled daily in Windows Task Scheduler. |
| `restore-database.bat <file>` | Restores a backup after asking for confirmation (NFR-12). |
| `reset-demo-data.bat` | Deletes all data and reloads the demo data, after asking for confirmation. |

## Manual setup (any operating system)

```bash
# Backend
cd backend
composer install
cp .env.example .env              # Windows: copy .env.example .env
php artisan key:generate
php artisan migrate --seed --force # creates the clubmanager database if it does not exist, then the tables and demo data
php artisan serve                 # API on http://127.0.0.1:8000

# Frontend, in a second terminal
cd frontend
npm install
npm run dev                       # website on http://localhost:5173
```

Vite forwards every `/api` request to `http://127.0.0.1:8000` (change it with the `VITE_API_URL` environment
variable), so both servers must be running.

- **SQLite instead of MySQL:** in `.env`, comment out the six `DB_` lines, uncomment `DB_CONNECTION=sqlite`, and create
  the empty file `backend/database/database.sqlite` before `php artisan migrate --seed`.
- **If `php artisan serve` fails** (some Herd PHP versions report "Unable to start curl module"), start PHP's server
  directly from `backend/public`:
  `php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`
- **Reset the demo data:** `php artisan migrate:fresh --seed`.
- **Database created before Deliverable 05:** `php artisan migrate` adds the new tables and
  `php artisan db:seed --class=Deliverable05Seeder` adds the indicators, statistics and staff records without touching
  your other data. `start.bat` does both automatically.

`APP_DEBUG=false` in `.env.example` keeps server errors generic (NFR-14). Set it to `true` only while debugging.

## Demo accounts

All demo accounts use the password **`Password123`**.

| Email | Role | What it shows |
|---|---|---|
| `admin@club.test` | Admin | Everything: users, club information, sports, teams, indicators, staff records, reports |
| `coach@club.test` | Coach of Football U17 and Football First Team | Only those teams; records results, statistics and attendance; reports on own teams |
| `coach2@club.test` | Coach of Basketball U19 and Volleyball Senior | Same, for those two teams |
| `staff@club.test` | Staff (players, teams, matches, training) | Registers players, records results, statistics and attendance; sees the staff list without contact details |
| `reception@club.test` | Staff with no modules | Only sports and teams; every other page answers 403 |
| `inactive@club.test` | Deactivated coach | Sign-in is refused with the generic message |

The demo data includes four sports, four teams, 18 players, completed matches with player statistics, training
sessions with attendance, performance indicators for every sport, and six coach and staff records.

## Run the tests

```bash
cd backend
php artisan test                  # PHPUnit feature tests, in-memory SQLite: your MySQL data is not touched
vendor/bin/pint --test            # PHP code style, PSR-12 (NFR-26)

cd ../frontend
npm run lint                      # ESLint
npm run build                     # production build into frontend/dist
```

## Project layout

```
backend/
  app/Http/Controllers/   Auth, Dashboard, Club, User, Sport, Team, Player, Match, Training,
                          Indicator, Statistics, Report and StaffMember controllers
  app/Support/            Access.php (roles and permissions, FR-04 to FR-06), Audit.php (change history, NFR-21),
                          AttendanceStats.php (FR-27)
  app/Models/             Club, User, Sport, Team, Player, GameMatch, TrainingSession, Attendance,
                          SportIndicator, PlayerStatistic, StaffMember, AuditLog
  config/clubmanager.php  Roles and Staff modules
  database/migrations/    Schema with foreign keys (NFR-22)
  database/seeders/       Demo data (DatabaseSeeder, Deliverable05Seeder)
  routes/api.php          All REST endpoints
  tests/Feature/          PHPUnit tests
frontend/
  src/api.js              fetch wrapper: sends the token, handles 401, 403, 422 and server errors
  src/auth.jsx            sign-in state and the UI copy of the permission rules
  src/components/         Layout, form and dialog helpers, bar chart, season picker
  src/pages/              one file per screen
scripts/windows/          setup, start, backup, restore and reset scripts
docs/                     deliverable notes, diagrams (architecture, ERD, class diagram) and the Deliverable 05 report
```

## API summary

All endpoints are under `/api` and return JSON. Everything except `POST /login` needs the header
`Authorization: Bearer <token>`. Invalid input returns `422` with one message per field, a missing or expired token
returns `401`, a missing permission returns `403`, and a delete that is blocked by linked records returns `409`.

| Method | Endpoint | Use case / requirement |
|---|---|---|
| POST | `/login`, `/logout` · GET `/me` | UC-01 · FR-01, FR-02 |
| GET | `/dashboard` | UC-02 · FR-40 |
| GET PUT | `/club` | FR-07 |
| GET POST PUT | `/users`, `/users/{id}` · POST `/users/{id}/deactivate`, `/reactivate`, `/unlock` | UC-03 · FR-03, FR-04, NFR-17 |
| GET POST PUT DELETE | `/sports`, `/sports/{id}` | UC-04 · FR-08 to FR-10 |
| GET POST PUT DELETE | `/teams`, `/teams/{id}` · POST DELETE `/teams/{id}/coaches` · GET `/coaches` | UC-04 · FR-11 to FR-15 |
| GET POST PUT DELETE | `/indicators`, `/indicators/{id}` · POST `/indicators/{id}/deactivate`, `/activate` | UC-05 · FR-33 |
| GET POST PUT DELETE | `/staff-members`, `/staff-members/{id}` · POST `/staff-members/{id}/deactivate`, `/reactivate` | UC-06 · FR-21, FR-22 |
| GET POST PUT | `/players`, `/players/{id}` · POST `/players/{id}/transfer`, `/archive` | UC-07 · FR-16 to FR-20 |
| GET POST PUT | `/training-sessions`, `/training-sessions/{id}` · POST `/training-sessions/{id}/cancel` | UC-08 · FR-23, FR-24 |
| POST | `/training-sessions/{id}/attendance` · GET `/teams/{id}/attendance` | UC-09 · FR-25 to FR-27 |
| GET POST PUT | `/matches`, `/matches/{id}` · POST `/matches/{id}/postpone`, `/cancel` | UC-10 · FR-28, FR-29, FR-31 |
| POST | `/matches/{id}/result` | UC-11 · FR-30, FR-32, FR-38 |
| PUT · GET | `/players/{id}/availability` · `/players/unavailable` | UC-12 · FR-37, FR-39 |
| GET | `/reports?type=players\|teams\|attendance\|matches\|performance&sport_id&team_id&player_id&from&to` | UC-13 · FR-41, FR-42 |
| GET PUT | `/matches/{id}/statistics` | UC-15 · FR-34, FR-35 |
| GET | `/players/{id}/statistics?season=`, `/teams/{id}/statistics?season=` | UC-15 · FR-36, NFR-23 |
