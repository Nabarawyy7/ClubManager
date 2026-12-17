# ClubManager System

A web system for managing a multi-sport club: sports departments, teams, players, and matches.
CSE 321 – Software Engineering, Egypt University of Informatics.

| Layer | Technology | Folder |
|---|---|---|
| Presentation | React 18 + Vite | [`frontend/`](frontend) |
| Application | Laravel 12 REST API + Sanctum tokens | [`backend/`](backend) |
| Data | MySQL 8 (SQLite also works for a quick local run) | `backend/database/migrations` |

**First implementation scope** (Deliverable 6): UC-01 Log In, UC-07 Register and Manage Players, UC-11 Record Match Result,
plus the sports, teams, match scheduling, and dashboard features these flows need.
See [`docs/FIRST_IMPLEMENTATION.md`](docs/FIRST_IMPLEMENTATION.md) for what works, what is not done yet, and a demo script.

**Deliverable 04** added training sessions and attendance (UC-08, UC-09), user accounts and roles (UC-03), player availability (UC-12), club information (FR-07), team editing (FR-12), and the architecture, ERD and class diagrams: see [`docs/DELIVERABLE_04.md`](docs/DELIVERABLE_04.md).

---

## Requirements

- PHP 8.2+ with the `pdo_mysql` (or `pdo_sqlite`) extension
- Composer 2
- Node.js 18+ and npm
- MySQL 8 (or skip it and use SQLite)

## 1. Run the backend (Laravel API)

```bash
cd backend
composer install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate
```

**Database: choose one**

- **MySQL**: create the database, then put your MySQL username and password in `.env`:
  ```sql
  CREATE DATABASE clubmanager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  ```
- **SQLite (fastest)**: in `.env`, comment out the six `DB_` lines and uncomment `DB_CONNECTION=sqlite`, then create the file:
  ```bash
  touch database/database.sqlite   # Windows: type nul > database\database.sqlite
  ```

Create the tables and load the demo data, then start the server:

```bash
php artisan migrate --seed
php artisan serve               # API on http://127.0.0.1:8000
```

To reset the demo data at any time: `php artisan migrate:fresh --seed`.

## 2. Run the frontend (React)

In a second terminal:

```bash
cd frontend
npm install
npm run dev                     # opens on http://localhost:5173
```

Vite forwards every `/api` request to `http://127.0.0.1:8000`, so both servers must be running.

## 3. Sign in

All demo accounts use the password **`Password123`**.

| Email | Role | What it shows |
|---|---|---|
| `admin@club.test` | Admin | Everything: sports, teams, coach assignment, players, scheduling, user accounts, club information |
| `coach@club.test` | Coach | Only Football U17 and Football First Team; records match results |
| `coach2@club.test` | Coach | Only Basketball U19 and Volleyball Senior |
| `staff@club.test` | Staff (players, teams, matches, training) | Registers players, records results and attendance |
| `reception@club.test` | Staff (no modules) | Sees only sports and teams; gets 403 for players and matches |
| `inactive@club.test` | Deactivated coach | Sign-in is refused with the generic message |

## 4. Run the tests

```bash
cd backend
php artisan test
```

The tests use an in-memory SQLite database, so they don't touch your MySQL data.
They cover the business rules of the three use cases (see the test list in `docs/FIRST_IMPLEMENTATION.md`).

Code style: `vendor/bin/pint --test` (PSR-12, NFR-26) and `npm run lint` in `frontend/`.

## Project layout

```
backend/
  app/Http/Controllers/   Auth, Dashboard, Club, User, Sport, Team, Player, Match, Training controllers
  app/Support/Access.php  Role and permission rules (FR-04, FR-05, FR-06)
  app/Support/Audit.php   Change history: who changed what and when (NFR-21)
  app/Models/             Club, User, Sport, Team, Player, GameMatch, TrainingSession, Attendance, AuditLog
  database/migrations/    MySQL schema with foreign keys (NFR-22)
  database/seeders/       Demo data
  routes/api.php          All REST endpoints
  tests/Feature/          PHPUnit tests
frontend/
  src/api.js              fetch wrapper; sends the token, handles 401/422
  src/auth.jsx            sign-in state and the UI copy of the permission rules
  src/pages/              Login, Dashboard, Players, Player form/profile, Availability, Teams, Sports, Matches, Match detail,
                          Training, Training session, Club, Users
docs/
  FIRST_IMPLEMENTATION.md
  DELIVERABLE_04.md       What changed in Deliverable 04
  diagrams/               Architecture, ERD and class diagrams (Graphviz .dot source + .png + .svg)
```

## API summary

All endpoints are under `/api` and return JSON. Everything except `POST /login` needs the header
`Authorization: Bearer <token>`. Invalid input returns `422` with one message per field, a missing or expired
token returns `401`, and a missing permission returns `403`.

| Method | Endpoint | Use case / FR |
|---|---|---|
| POST | `/login`, `/logout` · GET `/me` | UC-01 · FR-01, FR-02 |
| GET | `/dashboard` | UC-02 · FR-40 |
| GET POST PUT DELETE | `/sports`, `/sports/{id}` | FR-08 – FR-10 |
| GET POST PUT DELETE | `/teams`, `/teams/{id}` | FR-11 – FR-15 |
| POST DELETE | `/teams/{id}/coaches`, `/teams/{id}/coaches/{user}` · GET `/coaches` | FR-13 |
| GET POST PUT | `/players`, `/players/{id}` | UC-07 · FR-16, FR-17, FR-19, FR-20 |
| POST | `/players/{id}/transfer`, `/players/{id}/archive` | UC-07 A3, A4 · FR-18 |
| GET POST PUT | `/matches`, `/matches/{id}` | FR-28, FR-29, FR-31 |
| POST | `/matches/{id}/postpone`, `/matches/{id}/cancel` | FR-29 |
| POST | `/matches/{id}/result` | UC-11 · FR-30, FR-32, FR-38 |
| GET POST PUT | `/training-sessions`, `/training-sessions/{id}` | UC-08 · FR-23, FR-24 |
| POST | `/training-sessions/{id}/cancel` | UC-08 · FR-24 |
| POST | `/training-sessions/{id}/attendance` | UC-09 · FR-25, FR-26 |
| GET | `/teams/{id}/attendance` | UC-09 · FR-27 |
| GET PUT | `/club` | FR-07 |
| GET POST PUT | `/users`, `/users/{id}` | UC-03 · FR-03, FR-04 |
| POST | `/users/{id}/deactivate`, `/users/{id}/reactivate`, `/users/{id}/unlock` | UC-03 · FR-03, NFR-17 |
| PUT | `/players/{id}/availability` | UC-12 · FR-37 |
| GET | `/players/unavailable` | UC-12 · FR-39 |
