# CampusBridge

CampusBridge puts **scholarships, internships, campus events and student organizations** in one place. Students get recommendations that explain their reasons, deadline tracking with reminder emails, a calendar that warns about clashing events, and online study rooms. Organization reps publish events, campus reps approve new sign-ups, and administrators review listings before they go public.

The project has two parts: a **React** frontend (`frontend/`) and a **plain PHP 8.2 + MySQL 8** JSON API with no framework (`backend/`). It runs with **Docker** or on **AMPPS** plus Node.js.

> CampusBridge is a CS341 Web Technologies group project. It is not affiliated with, endorsed by or operated by any university. Every organization, opportunity, event and person in the sample database is fictional.

**Full documentation:** [docs/functional-documentation.md](docs/functional-documentation.md) describes every feature, rule, endpoint and function.

---

## Features

| Feature | Where |
| --- | --- |
| Home page with search and highlights | `pages/Home.jsx`, `routes/catalogue.php` |
| Unified search with typo tolerance, filters and sorting | `pages/Explore.jsx`, `search.php` |
| Opportunity, event and organization pages | `pages/Details.jsx`, `routes/catalogue.php` |
| Student sign-up approved by a campus rep | `pages/Approvals.jsx`, `routes/approvals.php` |
| Sign in, sign out, password reset by email | `pages/Account.jsx`, `pages/PasswordReset.jsx`, `routes/account.php`, `routes/password.php` |
| Profile with profile and cover pictures | `pages/Profile.jsx`, `routes/profile.php` |
| Interests and explainable recommendations | `pages/Student.jsx`, `recommend.php` |
| Save, "I'm interested" and Follow | `components/cards.jsx`, `POST /api/toggle` |
| Event RSVP with capacity limits | `pages/Details.jsx`, `routes/student.php` |
| Deadline tracker and reminder emails | `pages/Student.jsx`, `deadlines.php`, `reminders.php`, `bin/reminder-worker.php` |
| Calendar with clash detection and `.ics` export | `pages/Student.jsx`, `schedule.php`, `ics.php` |
| Campus-only events | `data/events.php` |
| Org reps: create, edit and delete their own events | `pages/Manage.jsx`, `routes/manage.php` |
| Admins: review queue, study materials, analytics | `pages/Admin.jsx`, `routes/admin.php`, `moderation.php`, `analytics.php` |
| Study resources with an IP declaration and rep review | `pages/Resources.jsx`, `routes/resources.php` |
| Background privacy and copyright scanner | `bin/scan-worker.php`, `resource_scan.php` |
| Study rooms: focus rooms with a shared Pomodoro timer, scheduled classes, chat and peer-to-peer video | `frontend/src/study-rooms/`, `backend/src/study-rooms/` |

Paths starting with `pages/` or `components/` are in `frontend/src/`; the `.php` files are in `backend/src/`.

---

## Run it with Docker

Requirements: [Docker Desktop](https://www.docker.com/products/docker-desktop/).

```bash
git clone https://github.com/Tanseychuong/campus_bridge.git
cd campus_bridge
docker compose up --build
```

| Open | What |
| --- | --- |
| http://localhost:8080 | CampusBridge (the React app) |
| http://localhost:8000/api/session | The PHP API directly (JSON) |
| http://localhost:8081 | phpMyAdmin (user `root`, password `campusbridge-dev`) |

- The first start imports `backend/database/schema.sql` and `seed.sql` and runs `npm install`, so it takes a minute or two.
- Code is shared with the containers: React changes appear at once, PHP changes apply on the next request.
- The `worker` service scans uploaded resources; the `reminders` service sends deadline reminders. Follow them with `docker compose logs -f worker` or `reminders`.
- If port 8000 is taken, create a `.env` file next to `docker-compose.yml` with `API_PORT=8010` (or any free port) and run `docker compose up -d --force-recreate api`.
- Reset the database (for example to refresh the sample dates): `docker compose down -v`, then `docker compose up`.

---

## Run it with AMPPS

Requirements: [AMPPS](https://ampps.com/) with PHP 8.2 and MySQL 8, and [Node.js 20+](https://nodejs.org/).

1. Copy the project into the AMPPS web folder, for example `C:\Program Files\Ampps\www\campus_bridge`.
2. Start Apache and MySQL in the AMPPS control panel (`mod_rewrite` must be on; it is by default).
3. In http://localhost/phpmyadmin create a database `campus_bridge` with collation `utf8mb4_unicode_ci`.
4. Import `backend/database/schema.sql`, then `backend/database/seed.sql`.
5. If your MySQL password is not the AMPPS default (`mysql`), copy `backend/src/config.local.example.php` to `backend/src/config.local.php` and enter it. This file is git-ignored.
6. Check the API: http://localhost/campus_bridge/backend/public/api/session should return JSON.
7. Start the React app:
   ```bash
   cd frontend
   npm install
   # PowerShell: $env:API_PROXY_TARGET="http://localhost/campus_bridge/backend/public"; npm run dev
   API_PROXY_TARGET=http://localhost/campus_bridge/backend/public npm run dev
   ```
   Open http://localhost:5173. Vite forwards every `/api/...` request to AMPPS.
8. In another terminal, start the scan worker: `php backend/bin/scan-worker.php`. Reading Office files needs PHP's `zip` extension. For 10 MB uploads set `upload_max_filesize = 10M` and `post_max_size = 12M`.
9. Send deadline reminders with `php backend/bin/reminder-worker.php --once` (by hand, or daily with Windows Task Scheduler).

Without AMPPS, any PHP 8.2 can serve the API: `php -S localhost:8000 -t backend/public backend/public/index.php`, then `npm run dev` in `frontend/`.

**Troubleshooting**

- "CampusBridge cannot reach its database": MySQL is not running, the database is not imported, or the password in `config.local.php` is wrong.
- "CampusBridge is not available": the API is not running, or `API_PROXY_TARGET` points to the wrong address.
- Sample dates look old: they are relative to the day `seed.sql` was imported. Re-import both files.
- Set `'debug' => true` in `config.local.php` to see error details while developing.

---

## Demo accounts

These exist only in the sample data. The password for all of them is `CampusBridge2026!`.

| Email | Role |
| --- | --- |
| `student@example.org` | Student, Hillside Campus |
| `riverside@example.org` | Student, Riverside Campus |
| `pending@example.org` | Student waiting for approval |
| `rep@example.org` | Org rep, Code & Circuits Society (Hillside) |
| `rep2@example.org` … `rep16@example.org` | Org reps for organizations 2–16 |
| `campus@example.org` / `campus2@example.org` | Campus reps for Hillside / Riverside |
| `admin@example.org` | Administrator |

Change or delete these accounts before any real use.

---

## Email

CampusBridge sends password reset links and deadline reminders. By default nothing is sent: emails are written to `backend/storage/mail.log`. To send real email, add a `mail` block with SMTP settings (for example Gmail with an app password) to `backend/src/config.local.php`.

---

## Project layout

```
campus_bridge/
├── frontend/                 React app (Vite)
│   └── src/
│       ├── App.jsx           route table
│       ├── api.js            fetch wrapper with the CSRF header
│       ├── session.jsx       signed-in user, fixed lists, flash messages
│       ├── components/       layout, cards, buttons, charts
│       ├── pages/            one file per area
│       ├── study-rooms/      study rooms and video calls
│       └── styles/app.css
├── backend/                  PHP JSON API
│   ├── public/index.php      front controller (the only public folder)
│   ├── src/
│   │   ├── http/             router, responses, presenters
│   │   ├── routes/           endpoints, one file per area
│   │   ├── data/             all SQL
│   │   ├── study-rooms/      study room rules and endpoints
│   │   └── *.php             search, recommendations, deadlines, scanner, email, ...
│   ├── bin/                  scan and reminder workers
│   ├── database/             schema.sql, seed.sql, migrations/
│   └── tests/                Unit and Feature (API) tests
├── docs/                     functional documentation
├── docker-compose.yml
└── .github/workflows/ci.yml
```

---

## Tests

The tests are in `backend/tests/` and run with PHPUnit. Feature tests create and delete their own database, `campus_bridge_test`.

```bash
cd backend
composer install

# Docker's MySQL (docker compose up must be running):
TEST_DB_PORT=3307 TEST_DB_PASSWORD=campusbridge-dev vendor/bin/phpunit

# AMPPS MySQL:
TEST_DB_PASSWORD=your-password vendor/bin/phpunit

# Logic only, no database:
vendor/bin/phpunit --testsuite unit
```

On PowerShell set the variables first: `$env:TEST_DB_PASSWORD="…"; vendor/bin/phpunit`.

GitHub Actions runs a PHP syntax check, all tests, `composer audit`, a Docker build and the React production build on every pull request and push to `main`.

---

## Known limitations

See [chapter 29 of the documentation](docs/functional-documentation.md#29-known-limitations).

## License

No license has been chosen yet, so all rights are reserved by the authors.
