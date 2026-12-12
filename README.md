# assignment-4-ai-powered-laravel
Assignment 4 - AI-Powered Laravel Project Auditing

**GitHub repository:** https://github.com/alaahaneen/assignment-4-ai-powered-laravel

An open-source Laravel application audited with AI agents and Claude Code skills, then fixed and re-audited.
The application is [inertiajs/pingcrm](https://github.com/inertiajs/pingcrm) (MIT; Laravel 11 backend, Inertia + Vue 3 frontend, SQLite):
multi-tenant accounts, users with owner/user roles, organizations ↔ contacts (Eloquent relationships), authentication, authorization, CRUD and a working UI.

## Repository layout

```
.
├── app/                  # the complete Laravel application (backend + Vue frontend)
│   ├── app/              #   PHP: controllers, models, policies, middleware …
│   ├── resources/js/     #   frontend: Vue 3 pages & components (Inertia)
│   ├── routes/ config/ database/ public/ bootstrap/ storage/
│   ├── composer.json package.json phpunit.xml artisan …
│   └── README.md         #   original PingCRM README
├── tests/                # PHPUnit suite (Feature + Unit) — run from app/
├── .claude/skills/       # the 5 audit skills used (see its README)
├── docs/                 # audit reports, improvements, evidence, screenshots
│   ├── SECURITY_REPORT.md
│   ├── PERFORMANCE_REPORT.md
│   ├── DATABASE_REPORT.md
│   ├── CODE_REVIEW_REPORT.md
│   ├── TESTING_REPORT.md
│   └── IMPROVEMENTS.md   # validation, priorities, the 5 fixes, before/after
└── .github/workflows/    # CI (runs the tests inside app/)
```

File paths quoted in the reports (e.g. `app/Models/Contact.php:15`) are relative to the Laravel root, i.e. `app/` in this repository.

## Branches

| Branch | Contents |
|---|---|
| `main` | Final deliverable: fixed application + skills + all reports |
| `audit` | Unmodified application + 5 skills + audit reports & baseline evidence (Tasks 2–4, **no application code changed**) |
| `fix/audit-top-5` | One commit per fix, regression tests, re-audit and before/after comparison (Task 5) |

The untouched upstream import is the first commit (`Baseline: import inertiajs/pingcrm …`).

## Run locally

Requires PHP 8.2+ (ext: gd, exif, pdo_sqlite, mbstring), Composer, Node 18+.

```sh
cd app
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm ci && npm run build
php artisan serve          # http://127.0.0.1:8000 — demo login: johndoe@example.com / secret
php artisan test           # runs ../tests on sqlite :memory: (never touches the dev DB)
```

## Results in one picture

![Before vs after](docs/images/before-after.png)

Details: [docs/IMPROVEMENTS.md](docs/IMPROVEMENTS.md).
