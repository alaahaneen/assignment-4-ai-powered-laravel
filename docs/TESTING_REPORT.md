# Testing & QA Report

> File paths in this report are relative to the Laravel root — `app/` in this repository (e.g. `app/Models/Contact.php` → `app/app/Models/Contact.php`).

> These are the **baseline (pre-fix)** audit results. Validation, prioritisation, the 5 fixes and the before/after re-audit are in [IMPROVEMENTS.md](IMPROVEMENTS.md).

**Skill:** [`laravel-testing`](../.claude/skills/laravel-testing/SKILL.md) · **Scope:** Functional testing, Edge cases, Error handling
**Target:** `audit` branch (unchanged) · **Runner:** PHPUnit 11 (project default — not switched to Pest) · **Coverage driver:** none installed → route-to-test matrix built by hand

## ⚠️ Safety finding first: the test suite deletes the development database

`phpunit.xml:24-25` has the test-database lines commented out:

```xml
<!-- <env name="DB_CONNECTION" value="sqlite"/> -->
<!-- <env name="DB_DATABASE" value=":memory:"/> -->
```

`.env` points SQLite at `database/database.sqlite`, and both feature tests use `RefreshDatabase`, so `php artisan test` **drops and re-migrates the real dev database**. This was reproduced unintentionally during Task 1: after the first `php artisan test`, the seeded demo user was gone and login failed until the DB was re-seeded.

During the audit, tests were therefore only run with an environment override (no file change):
`DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/phpunit` — `database.sqlite` SHA-1 `81ba5868…` identical before and after.

## Test run (baseline)

| Suite | Tests | Result |
|---|---|---|
| Unit — `ExampleTest` (`assertTrue(true)` placeholder) | 1 | Pass |
| Feature — `ContactsTest` (index, search, trashed hidden, `trashed=with`) | 4 | Pass |
| Feature — `OrganizationsTest` (same 4 scenarios) | 4 | Pass |
| **Total** | **9 tests, 176 assertions** | **OK** (0.18 s, 42.5 MB) |

## Coverage matrix (27 application routes)

| Route | Method | Tested? | Notes |
|---|---|---|---|
| `/login` | GET / POST | No | success, bad credentials, validation, 5-attempt throttle untested |
| `/logout` | DELETE | No | |
| `/` | GET | No | no guest-redirect test |
| `/contacts` | GET | **Yes** | allowed + search + trashed; no guest/tenant-scope/pagination test |
| `/contacts/create`, `POST /contacts` | GET / POST | No | no validation-failure tests (max lengths, country 2, foreign `organization_id`) |
| `/contacts/{contact}/edit`, `PUT`, `DELETE`, `/restore` | various | No | **no denied test → cross-tenant access returns 200** |
| `/organizations` | GET | **Yes** | same gaps as contacts |
| `/organizations/create`, `POST`, `{organization}/edit`, `PUT`, `DELETE`, `/restore` | various | No | |
| `/users`, `/users/create`, `POST`, `{user}/edit`, `PUT`, `DELETE`, `/restore` | various | No | demo guard, unique email, upload, owner toggle, self-delete untested |
| `/reports` | GET | No | |
| `/img/{path}` | GET | No | missing file → 500 |
| `/up` | GET | No | |

**2 of 27 routes partly tested. Zero denied-authorization (403/404) tests, zero guest-redirect tests, zero validation-failure tests, zero write-path tests.**

## Findings

| # | Issue | File & Line | Severity | Suggested Solution |
|---|---|---|---|---|
| T1 | Test suite wipes the dev DB (no test DB configured; `RefreshDatabase`) — **reproduced** | `phpunit.xml:24-25` | **High** | Uncomment the SQLite `:memory:` lines (or add `.env.testing`) |
| T2a | No authorization tests; cross-tenant access to contacts/organizations/users and non-owner privilege escalation go undetected (both reproduced by probe) | `tests/Feature/*`; `Contact.php:15-17`, `Organization.php:15-17`, `User.php:51-53`; `UsersController.php:91, 95` | **High** | Allowed + denied tests for every `{model}` route and for owner-only actions |
| T2b | No write-path tests (store/update/destroy/restore) | all CRUD controllers | **Medium** | Feature tests with `assertDatabaseHas` / `assertSoftDeleted` |
| T2c | No auth/login tests; lockout after 5 attempts never exercised | `app/Http/Requests/Auth/LoginRequest.php:62` | **Medium** | Login success/failure/lockout tests |
| T3 | No exception rendering for Inertia (empty `withExceptions`, no `Error.vue`): 403/404/419/500 show raw HTML in a modal; expired session (419) does not redirect back | `bootstrap/app.php:27-29` | **Medium** | `$exceptions->respond()` → `Inertia::render('Error')`; `back()` on 419 |
| T4 | Image endpoint returns **500** for missing file / bad path (`FileNotFoundException` unhandled) | `app/Http/Controllers/ImagesController.php:21` | **Medium** | Catch → `abort(404)`; tests |
| T5 | User can delete their own account (probe: 302, trashed) | `UsersController.php:108-117` | **Medium** | Block self-delete / last owner |
| T6 | Demo-user guard on update/destroy but not restore; untested | `UsersController.php:82, 110, 119` | **Medium** | Guard tests; decide on restore |
| T7 | User can be created without password (probe: created) | `UsersController.php:48` | **Low** | `required` + min length; test |
| T8 | Validation rules exist and work (101-char org name rejected; foreign `organization_id` rejected) but are untested | `OrganizationsController.php:43`; `ContactsController.php:55-57` | **Low** | `assertInvalid` boundary tests (50/51, 100/101, country 2/3) |
| T9 | `logout` route lacks `auth` middleware (guest gets harmless 302) | `routes/web.php:33-34` | **Low** | `->middleware('auth')` |
| T10 | Placeholder unit test | `tests/Unit/ExampleTest.php:12-15` | **Low** | Replace with real unit tests (scopes, `isDemoUser`, password mutator) |

## Checked and OK
- Every CRM route except `login`, `logout`, `img`, `up` has `auth`; guests get 302 → `/login`.
- Unknown IDs → 404 (`firstOrFail`); index queries tenant-scoped.
- `organization_id` on contacts validated against the caller's account.
- Existing tests pass and use `RefreshDatabase` + factories correctly (once the test DB is isolated).
- Login regenerates session; logout invalidates and regenerates token; throttle (5 attempts, `email|ip`) exists.
