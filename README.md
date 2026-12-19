# Attendance App

A Laravel + Inertia + React attendance web application for clocking in and out, reviewing attendance history, and importing/exporting recap spreadsheets.

## Features

- **Clock in / clock out** once per day, with automatic **On time** / **Late** status.
- **Dashboard** with today's attendance and the five most recent previous records.
- **Attendance log** with pagination and status badges.
- **Roles**:
    - `employee` — sees only their own attendance.
    - `hr` — sees all users, can filter by user, import files, and export reports.
- **Spreadsheet import** (CSV or Excel 2003 XML `.xls`) for attendance recorded before the web app existed.
- **Spreadsheet export** (CSV or Excel 2003 XML `.xls`) from the attendance log.
- **Authentication** via Laravel Fortify: login, registration, password reset, email verification, two-factor authentication, and passkeys.

## Tech Stack

| Layer           | Technology                                         |
| --------------- | -------------------------------------------------- |
| Backend         | PHP 8.3+ (project target: PHP 8.5), Laravel 13     |
| Auth            | Laravel Fortify                                    |
| Frontend        | Inertia.js v3, React 19, TypeScript                |
| Styling         | Tailwind CSS v4, Radix UI, shadcn-style components |
| Build           | Vite (vite-plus)                                   |
| Routing helpers | Laravel Wayfinder                                  |
| Tests           | Pest 5                                             |
| Static analysis | Larastan / PHPStan                                 |
| Formatting      | Laravel Pint                                       |

## Requirements

- PHP 8.3 or newer with the usual Laravel extensions (this project is developed on PHP 8.5)
- Composer
- Node.js 22.18+, 24.11+, or 26+ and npm (required by vite-plus)
- A database: SQLite is used out of the box; MySQL/MariaDB or PostgreSQL are optional

## Getting Started

These steps assume a fresh clone with no `.env` file.

### Quick setup

```bash
composer run setup
php artisan db:seed
```

`composer run setup` installs PHP and JavaScript dependencies, creates `.env` from `.env.example` (if missing), generates the app key, runs the migrations (Laravel creates the SQLite file automatically when needed), and builds the frontend. It does **not** seed sample users, so run `php artisan db:seed` once to create the accounts below.

### Manual setup

macOS / Linux:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
```

Windows PowerShell:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
```

Windows Command Prompt:

```bat
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
```

If Laravel asks whether to create the SQLite database, answer **yes**. `npm install` must finish before the frontend can be served.

### Start the app

```bash
composer run dev
```

`composer run dev` runs the Laravel server, queue listener, Vite, and (on platforms with `pcntl`) the log viewer together. Alternatively, run the pieces yourself:

```bash
php artisan serve
npm run dev
```

Open the URL printed by `php artisan serve` (by default `http://127.0.0.1:8000`) or the `APP_URL` configured in `.env`.

### Using MySQL instead of SQLite

A fresh clone uses SQLite from `.env.example`. To use MySQL/MariaDB:

1. Create an empty database, for example `attendance`.
2. Update `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=attendance
DB_USERNAME=root
DB_PASSWORD=
```

3. Run the migrations and seeds:

```bash
php artisan migrate --seed
```

`composer run setup` leaves an existing `.env` untouched, so it is safe to change the database settings before or after setup.

### Seed accounts

`php artisan migrate --seed` (or `php artisan db:seed` when the database already exists) creates:

| Role     | Email                   | Password   |
| -------- | ----------------------- | ---------- |
| HR       | `hr@example.com`        | `password` |
| Employee | `employee1@example.com` | `password` |
| Employee | `employee2@example.com` | `password` |

> The seeder uses fixed email addresses, so run it only once on an empty database. Running it again fails on the unique email constraint. To reset everything, use `php artisan migrate:fresh --seed` (this drops all tables and data).

Registration is enabled. New users are created with the `employee` role. To promote a user to HR:

```bash
php artisan tinker --execute "App\Models\User::where('email', 'user@example.com')->update(['role' => 'hr']);"
```

> Email verification is required for the attendance routes. In local development `MAIL_MAILER=log`, so verification and password-reset links are written to `storage/logs/laravel.log`. Seeded users are already verified.

## Usage

### Clock in / out

Open **Clock In & Clock Out** from the sidebar. A user can clock in once per calendar day and clock out once after clocking in. The clock-in status is derived server-side:

- Clock in at or before `08:00:00` → **On time**
- Clock in after `08:00:00` → **Late**

The cutoff is `Attendance::LATE_AFTER` in `app/Models/Attendance.php`. Times use the application timezone, which is currently `UTC` in `config/app.php`.

### Attendance log

Open **Attendance Log** from the sidebar. Records are paginated 10 per page, newest first.

- Employees see only their own records.
- HR sees every record and can filter by user.

### Export (HR only)

The attendance log offers **Export CSV** and **Export XLS**, honoring the active user filter:

| Format | Details                                                  |
| ------ | -------------------------------------------------------- |
| CSV    | UTF-8 with BOM, spreadsheet-formula injection protection |
| XLS    | Excel 2003 XML spreadsheet (`.xls`)                      |

Columns: `Date`, `User`, `Role`, `Clock in`, `Clock out`, `Status`.

### Import (HR only)

Use **Import** on the attendance log to upload a `.csv` or `.xls` file (max 5 MB).

Required columns:

- `Date`
- `Clock in`
- `User` **or** `Email`

Optional columns: `Clock out`, `Status`.

Header names are case-insensitive and tolerate spaces, underscores, and hyphens. Accepted aliases include:

- Date: `Date`
- User: `User`, `Name`, `User Name`, `Employee`, `Employee Name`
- Email: `Email`, `User Email`, `Employee Email`
- Clock in: `Clock in`, `Clockin`, `In`
- Clock out: `Clock out`, `Clockout`, `Out`
- Status: `Status`

Value formats:

- **Dates:** `YYYY-MM-DD`, `DD/MM/YYYY`, or `YYYY/MM/DD`
- **Times:** `HH:MM`, `HH:MM:SS`, or an Excel fractional-day value (for example `0.3333`)
- **Status:** `late`, `on time`, `ontime`, or blank (derived from the clock-in time)

Import behavior:

- Users are matched by email first, then by unique name. Ambiguous or unknown users are skipped.
- A record for the same user and date is updated instead of duplicated.
- Invalid rows are skipped and reported. If no rows are valid, the import fails with a validation error.
- Only Excel 2003 XML spreadsheets are supported for `.xls`. Binary `.xls` and `.xlsx` files are not supported — save the file as CSV instead.

## Routes

| Method | URI                             | Name                   | Access                            |
| ------ | ------------------------------- | ---------------------- | --------------------------------- |
| GET    | `/`                             | `home`                 | Public                            |
| GET    | `/dashboard`                    | `dashboard`            | Authenticated, verified           |
| GET    | `/attendance`                   | `attendance.index`     | Authenticated, verified           |
| POST   | `/attendance/clock-in`          | `attendance.clock-in`  | Authenticated, verified           |
| POST   | `/attendance/clock-out`         | `attendance.clock-out` | Authenticated, verified           |
| GET    | `/attendance/log`               | `attendance.log`       | Authenticated, verified           |
| POST   | `/attendance/import`            | `attendance.import`    | HR                                |
| GET    | `/attendance/export/{csv\|xls}` | `attendance.export`    | HR                                |
| GET    | `/settings/profile`             | `profile.edit`         | Authenticated                     |
| GET    | `/settings/security`            | `security.edit`        | Authenticated, password confirmed |
| GET    | `/settings/appearance`          | `appearance.edit`      | Authenticated, verified           |

## Data Model

### `users`

| Column              | Type                | Notes                        |
| ------------------- | ------------------- | ---------------------------- |
| `id`                | bigint, PK          |                              |
| `name`              | string              |                              |
| `email`             | string, unique      |                              |
| `email_verified_at` | timestamp, nullable |                              |
| `password`          | string              | Hashed                       |
| `role`              | string(20)          | `employee` (default) or `hr` |
| `two_factor_*`      | various, nullable   | Fortify two-factor columns   |
| timestamps          |                     |                              |

### `attendance`

| Column       | Type                | Notes                                     |
| ------------ | ------------------- | ----------------------------------------- |
| `id`         | bigint, PK          |                                           |
| `users_id`   | bigint, FK          | References `users.id`, cascades on delete |
| `date`       | date                | Unique per user                           |
| `clock_in`   | time, nullable      |                                           |
| `clock_out`  | time, nullable      |                                           |
| `status`     | string(20)          | `on_time` or `late`                       |
| `created_at` | timestamp, nullable |                                           |

A unique index on `(users_id, date)` guarantees one attendance record per user per day.

## Database Export

The configured database schema and live data for `users` and `attendance` can be exported to a SQL file with:

```bash
php artisan attendance:export-database
```

The default output is `database/attendance.sql`. Choose a custom location with `--path=`:

```bash
php artisan attendance:export-database --path=database/backups/attendance.sql
```

The command builds the dump dynamically from the live database connection (`SHOW CREATE TABLE` plus current rows); it does not contain hardcoded records. **It requires a MySQL/MariaDB connection** and does not work with the default SQLite database.

Restore the dump with a MySQL client:

```bash
mysql -u root -p attendance < database/attendance.sql
```

On Windows PowerShell, `<` redirection is not supported, so use:

```powershell
Get-Content database/attendance.sql | mysql -u root -p attendance
```

## Project Structure

```text
app/
├── AttendanceStatus.php          # on_time / late enum
├── Role.php                      # employee / hr enum
├── Console/Commands/
│   └── ExportAttendanceDatabase.php  # attendance:export-database
├── Http/Controllers/
│   ├── AttendanceController.php  # clock, log, import, export
│   ├── DashboardController.php
│   └── Settings/
├── Models/
│   ├── Attendance.php
│   └── User.php
database/
├── attendance.sql                # generated database export
├── factories/                    # UserFactory, AttendanceFactory
├── migrations/
├── seeders/DatabaseSeeder.php
resources/js/
├── pages/
│   ├── attendance/clock.tsx
│   ├── attendance/log.tsx
│   └── dashboard.tsx
routes/
├── web.php
└── settings.php
tests/
├── Feature/Http/Controllers/AttendanceControllerTest.php
└── Feature/DashboardTest.php
```

## Development

### Run checks

```bash
composer test          # Pint check + PHPStan + Pest
composer run lint      # Pint (fix)
npm run check          # frontend lint/format checks
npm run check:fix      # frontend fixes
npm run types:check    # TypeScript
vendor/bin/pest        # tests only
```

### Run a single test

```bash
php artisan test --compact tests/Feature/Http/Controllers/AttendanceControllerTest.php
php artisan test --compact --filter="clock out"
```

Tests use an in-memory SQLite database, as configured in `phpunit.xml`.

### Frontend changes not appearing

Rebuild the assets:

```bash
npm run build
```

Or keep Vite running with `npm run dev` / `composer run dev`.

### Windows / PowerShell notes

- If PowerShell refuses to run `npm` with `npm.ps1 cannot be loaded because running scripts is disabled`, use Command Prompt or call `npm.cmd` directly (for example `npm.cmd install` and `npm.cmd run dev`).

## License

MIT
