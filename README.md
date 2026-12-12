# assignment-4-ai-powered-laravel
Assignment 4 - AI-Powered Laravel Project Auditing

## TrialLarvelWithAI — AI-assisted Laravel audit

A test-bed for auditing a real open-source Laravel app with AI agents and Claude Code skills.
The application is [inertiajs/pingcrm](https://github.com/inertiajs/pingcrm) (MIT; Laravel 11, Inertia + Vue 3, SQLite):
multi-tenant accounts, users with owner/user roles, organizations ↔ contacts (Eloquent relationships), auth, CRUD and a working UI.

## Branches

| Branch | Contents |
|---|---|
| `main` | Upstream PingCRM, unmodified (baseline install) |
| `audit` | + 5 audit skills in `.claude/skills/` + audit reports & baseline evidence in `docs/` — **no application code changed** |
| `fix/audit-top-5` | + fixes for the top 5 validated issues (one commit each), regression tests, re-audit and before/after comparison |

## Deliverables

- `app/` … the Laravel application · `tests/` … PHPUnit suite (9 → 45 tests on the fix branch)
- `.claude/skills/` … the skills used ([README](.claude/skills/README.md))
- `docs/` … [SECURITY_REPORT](docs/SECURITY_REPORT.md) · [PERFORMANCE_REPORT](docs/PERFORMANCE_REPORT.md) · [DATABASE_REPORT](docs/DATABASE_REPORT.md) · [CODE_REVIEW_REPORT](docs/CODE_REVIEW_REPORT.md) · [TESTING_REPORT](docs/TESTING_REPORT.md) · [IMPROVEMENTS](docs/IMPROVEMENTS.md) (validation, priorities, fixes, before/after)

## Run locally

```sh
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm ci && npm run build
php artisan serve          # http://127.0.0.1:8000  — demo login: johndoe@example.com / secret
php artisan test           # uses sqlite :memory: (never the dev DB)
```

---

*Original upstream README follows.*

# Ping CRM

A demo application to illustrate how Inertia.js works.

![](https://raw.githubusercontent.com/inertiajs/pingcrm/master/screenshot.png)

## Installation

Clone the repo locally:

```sh
git clone https://github.com/inertiajs/pingcrm.git pingcrm
cd pingcrm
```

Install PHP dependencies:

```sh
composer install
```

Install NPM dependencies:

```sh
npm ci
```

Build assets:

```sh
npm run dev
```

Setup configuration:

```sh
cp .env.example .env
```

Generate application key:

```sh
php artisan key:generate
```

Create an SQLite database. You can also use another database (MySQL, Postgres), simply update your configuration accordingly.

```sh
touch database/database.sqlite
```

Run database migrations:

```sh
php artisan migrate
```

Run database seeder:

```sh
php artisan db:seed
```

Run the dev server (the output will give the address):

```sh
php artisan serve
```

You're ready to go! Visit Ping CRM in your browser, and login with:

- **Username:** johndoe@example.com
- **Password:** secret

## Running tests

To run the Ping CRM tests, run:

```
phpunit
```
