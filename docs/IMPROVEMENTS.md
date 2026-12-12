# Audit Findings, Validation & Improvements — TrialLarvelWithAI

> File paths in this report are relative to the Laravel root — `app/` in this repository (e.g. `app/Models/Contact.php` → `app/app/Models/Contact.php`).

> Consolidated audit (Task 3), validation of the agents' results (Task 4) and the fixes with before/after comparison (Task 5). Per-category details are in the five `*_REPORT.md` files next to this one.

**Application:** [inertiajs/pingcrm](https://github.com/inertiajs/pingcrm) @ `59c77d0` (MIT) — Laravel 11.41.3, Inertia 1.x + Vue 3, SQLite.
**Audit date:** 2026-12-12 · **Branch audited:** `audit` (no application code changed — `git diff main -- app routes config database bootstrap resources tests phpunit.xml` is empty).
**Method:** five project-scoped skills in [`.claude/skills/`](../.claude/skills/README.md), each run by a separate read-only sub-agent, then every finding re-checked by hand against the code and, where possible, reproduced with a probe or measurement.

| Skill | Category | Detailed report |
|---|---|---|
| `laravel-security` | Security Audit | [docs/SECURITY_REPORT.md](SECURITY_REPORT.md) |
| `laravel-performance-audit` | Performance Audit | [docs/PERFORMANCE_REPORT.md](PERFORMANCE_REPORT.md) |
| `eloquent-performance` | Database Optimization | [docs/DATABASE_REPORT.md](DATABASE_REPORT.md) |
| `laravel-conventions` | Code Review & Architecture | [docs/CODE_REVIEW_REPORT.md](CODE_REVIEW_REPORT.md) |
| `laravel-testing` | Testing & QA | [docs/TESTING_REPORT.md](TESTING_REPORT.md) |

Raw evidence (scripts, probe output, benchmarks, query plans, `composer audit` JSON): [`docs/evidence/before/`](evidence/before/).

---

## Part 1 — Audit results (Task 3)

Duplicates across agents are merged into one row. "Evidence" says how the finding was confirmed: **P** = reproduced by HTTP probe, **M** = measured, **C** = confirmed by reading code, **A** = tool output (`composer audit`, PHPStan).

| # | Issue | File & Line | Severity | Evidence | Suggested Solution |
|---|---|---|---|---|---|
| S1 | Cross-tenant IDOR → **account takeover**. Route-model binding ignores `account_id`; any logged-in user of account B can read/edit/delete/restore account A's users, contacts and organizations, and reset A's owner password. | `app/Models/User.php:51-54`, `Contact.php:15-18`, `Organization.php:15-18`; used by `UsersController.php:65-124`, `ContactsController.php:71-131`, `OrganizationsController.php:57-106` | **Critical** | P (200/303 on foreign records; attacker logged in with reset password) | Scope `resolveRouteBinding` to `Auth::user()->account_id` (404 for foreign IDs) + Policies |
| S2 | Vertical privilege escalation: non-owner users can create owners, promote themselves (`owner=1`), delete/restore users, reset colleagues' passwords. No Policy/Gate anywhere. | `UsersController.php:42-63, 80-106, 108-124` | **High** | P (non-owner became owner) | `UserPolicy` (owner-only create/delete/restore; owner flag only by owners) + `$this->authorize()` |
| T1 | Test suite wipes the development database: `phpunit.xml` has the test-DB lines commented out, so `RefreshDatabase` runs against `database/database.sqlite`. **This actually happened during setup** (first `php artisan test` emptied the seeded DB → login failed). | `phpunit.xml:24-25` | **High** | P (reproduced during Task 1) | Enable `DB_CONNECTION=sqlite` / `DB_DATABASE=:memory:` in `phpunit.xml` |
| S3 | Global `Model::unguard()` disables mass-assignment protection for every model; `User::$fillable` is dead and wrong (`name` is not a column). Not exploitable today (only validated keys are passed), but one future `create($request->all())` lets users set `account_id`/`owner`. | `app/Providers/AppServiceProvider.php:28`, `app/Models/User.php:22-26` | **Medium** (latent) | C | Remove `unguard()`, declare deliberate `$fillable` per model |
| T2 | Very thin test suite: 9 tests (1 placeholder) cover 2 of 27 routes; no write-path, auth, authorization (allowed/denied), validation or rate-limit tests — which is why S1/S2 went unnoticed. | `tests/Feature/*`, `tests/Unit/ExampleTest.php:12-15` | **Medium** | A (route → test matrix) | Feature tests for every protected route: allowed + denied + validation failure |
| D1 | Contacts / organizations list sorted without a usable index → `USE TEMP B-TREE FOR ORDER BY` on every page; cost grows with table size. | `app/Models/Contact.php:32`, `OrganizationsController.php:20`, migrations `..._create_contacts_table.php:16`, `..._create_organizations_table.php:16` | **Medium** (at scale) | M (scaled: `/contacts` 6.5 ms DB; plan shows temp B-tree) | Composite indexes `(account_id,last_name,first_name)` and `(account_id,name)` |
| P1 | Contact create/edit pages load **every** organization of the account (`select *`, unbounded) for the dropdown. | `ContactsController.php:40-45, 88-92` | **Medium** | M (5,000 orgs → 151 KB payload, 28–38 ms) | `get(['id','name'])` now; async search-select when accounts grow |
| S4 | Login throttle bypass: `TrustProxies::$proxies = '*'` makes `$request->ip()` client-controlled; throttle key is `email|ip`. | `app/Http/Middleware/TrustProxies.php:15`, `LoginRequest.php:83` | **Medium** | C | Trust only real proxy IPs; add per-email limiter |
| S5 | Glide image endpoint is public, unsigned, unbounded (`$request->all()` → any size) and returns **500** for missing files. | `routes/web.php:140-142`, `ImagesController.php:14-21` | **Medium** | P (500 without login) | `auth` + signed URLs + `max_image_size`; catch `FileNotFoundException` → 404 |
| S6 | Weak password handling: `password` is `nullable` with no rules; mutator stores a pre-hashed string verbatim. | `UsersController.php:48, 90`, `User.php:66-69` | **Medium** | P (user created without password) | `required` + `Password::defaults()`; `'password' => 'hashed'` cast |
| S7 | 101 known advisories in locked dependencies (15 packages, Laravel 11.41.3 is past security support). Most are not reachable in this configuration. | `composer.lock` | **Medium** | A | `composer update` within supported versions; plan upgrade to a supported Laravel major |
| T3 | No exception rendering for Inertia: `withExceptions` is empty and there is no `Error.vue`, so 403/404/419/500 show raw HTML in a modal. | `bootstrap/app.php:27-29` | **Medium** | C | `$exceptions->respond()` rendering an Inertia error page |
| C1 | Validation rules duplicated between `store` and `update` in all 3 CRUD controllers (no Form Requests). | `ContactsController.php:52-65 / 99-113`, `OrganizationsController.php:42-51 / 79-88`, `UsersController.php:44-51 / 86-93` | **Medium** | C | `Store/Update*Request` Form Requests |
| C2 | Users index is unpaginated (`->get()`), unlike the other two lists; also the only PHPStan level-5 error. | `UsersController.php:22-26` | **Low** (6 users) | A | `paginate(10)->withQueryString()->through()` |
| C3 | Validation allows 50 chars for user names, but columns are `string(25)`. | `UsersController.php:45-46, 87-88` vs `..._create_users_table.php:17-18` | **Low** (SQLite ignores length) | C | `max:25` or widen columns |
| C4 | Scheduler runs `migrate:fresh --seed --force` daily with no environment guard (upstream demo reset). | `routes/console.php:6` | **Low** (no scheduler process is deployed) | C | `->environments(['demo'])` |
| C5 | Duplicated trashed-filter / route-binding / name logic across models; untyped legacy accessors; magic strings; dead code (API limiter, `HOME`, unused Sanctum). | `Contact.php`, `Organization.php`, `User.php`, `AppServiceProvider.php:21-47` | **Low** | C | Traits (`FiltersTrashed`, `HasFullName`), typed scopes, remove dead code |
| P2 | Deploy does not run `php artisan optimize` (config/route/event caches off); deploy hook `compile` runs `migrate:fresh --seed`. | `Procfile:1`, `composer.json:57-58` | **Low** | A (`artisan about`) | `php artisan optimize` in deploy; `migrate --force` in release phase |
| P3 | All pages bundled eagerly (`import.meta.glob(..., {eager:true})`) → 279 KB JS (94 KB gzip) on every page, including Login. | `resources/js/app.js:7` | **Low** | M | Lazy page imports |
| D2 | Over-fetching: `select *` for data rendered as 1–4 columns (`with('organization')`, org-edit contacts list, users list). | `ContactsController.php:21`, `OrganizationsController.php:71`, `UsersController.php:22-25` | **Low** | C | Column lists, `with('organization:id,name')` |
| D3 | No `Model::preventLazyLoading()` safety net for future N+1. | `AppServiceProvider.php:34-39` | **Low** | C | Enable outside production |
| P4 | SSR enabled but no SSR process runs → one failed local connection per full page load. | `config/inertia.php:21`, `Procfile:1` | **Low** | M (0.27 ms) | Disable SSR or run `inertia:start-ssr` |
| — | **N+1 queries: none found.** Every route runs 1–4 queries (+1 session-auth query) with no repeated SQL shape; the contacts list already eager-loads `organization`. | all controllers | — | M | — |
| — | **SQL injection, XSS, CSRF: no issues found** (bound LIKE parameters, no raw SQL; only `v-html` renders paginator labels; CSRF middleware active — probe returned 419). | — | — | P / C | — |

---

## Part 2 — Validation of the agents' results (Task 4)

### 2.1 Validated issues — actual cause and impact

Each issue below was independently re-verified (not just read from an agent's report).

**1. S1 — Cross-tenant IDOR / account takeover (Critical, confirmed by probe)**
- *Actual cause:* PingCRM overrides `resolveRouteBinding()` on all three models to add `withTrashed()` (so deleted records can be restored), and in doing so builds a fresh query `where('id', $value)` with **no `account_id` constraint**. There is no Policy, Gate or global scope anywhere in the app (`grep` for `Gate::|authorize(|Policies|addGlobalScope` is empty), and the only middleware on these routes is `auth`. Index pages are correctly scoped through `Auth::user()->account->…`, which hides the problem in the UI — but IDs are sequential integers, so any ID can be typed in.
- *Impact:* complete break of the multi-tenant boundary. Probe (second tenant "Evil Corp" in a DB copy): GET foreign contact edit → **200** with PII; PUT foreign contact → renamed; DELETE foreign organization → soft-deleted; PUT foreign owner user with `password` → **attacker logged in as the victim account owner**.

**2. S2 — Non-owners can manage users / self-promote (High, confirmed by probe)**
- *Actual cause:* the `owner` boolean exists in the schema and UI, but nothing on the server reads it for authorization. `UsersController::update` passes `Request::only(..., 'owner')` straight to `update()`, and `store` accepts `owner` from the request. The "Manage Users" menu is visible to everyone.
- *Impact:* any employee account can become owner, create more owners, delete colleagues and reset their passwords — the owner/user role model is decorative.

**3. T1 — Running the tests deletes the development database (High, reproduced)**
- *Actual cause:* `phpunit.xml` ships with `<env name="DB_CONNECTION" value="sqlite"/>` and `DB_DATABASE=:memory:` commented out. `.env` uses SQLite at `database/database.sqlite`, and both feature tests use `RefreshDatabase`, which drops and re-migrates that file.
- *Impact:* observed directly in Task 1: after the first `php artisan test`, the seeded demo user was gone and login silently failed. Any developer who runs the tests loses their local data; in CI with a shared DB it would wipe that DB.

**4. S3 — Global `Model::unguard()` (Medium, latent — confirmed by reading code)**
- *Actual cause:* `AppServiceProvider::register()` calls `Model::unguard()`, so `$fillable`/`$guarded` are ignored application-wide. `User::$fillable` (`name`, `email`, `password`) is leftover from the Laravel skeleton and doesn't even match the schema.
- *Impact today:* low — the controllers pass only `Request::validate()` output (which contains only validated keys), and `account_id` is set by the relationship. *Impact tomorrow:* the first `Model::create($request->all())` lets a user set `account_id` or `owner`; mass-assignment protection is the safety net and it is switched off. This is exactly the client's "Mass Assignment" check item.

**5. D1 — List sorting without a composite index (Medium at scale, measured)**
- *Actual cause:* migrations create single-column `account_id` indexes, but every list query is `WHERE account_id=? ORDER BY last_name, first_name` (or `name`). SQLite (and MySQL/Postgres alike) must collect all the account's rows and sort them in a temp B-tree before applying `LIMIT 10`.
- *Impact:* negligible at seed size (100 rows: 0.09 ms), but linear in account size: 50,000 contacts → 6.5 ms of DB time on `/contacts`, 200,000 → 13 ms (DB agent). The page query becomes O(page size) with the composite index.

**6. P1 — Unbounded organization dropdown (Medium, measured)**
- *Actual cause:* `create()`/`edit()` call `->organizations()->orderBy('name')->get()->map->only('id','name')` — every row, every column hydrated into a model, then trimmed in PHP.
- *Impact:* 100 orgs: 4 KB / 1 ms. 5,000 orgs: **151 KB** of JSON and **28–38 ms** per page view of `/contacts/create` and `/contacts/{id}/edit` (≈30× the list page).

### 2.2 False positives and exaggerated results

| Claim (agent) | Verdict | Why |
|---|---|---|
| "SSR enabled with no SSR server → wasted latency on each first load" — **Medium** (performance agent) | **Exaggerated → Low** | Measured the failed connection to `127.0.0.1:13714`: **0.27 ms**. Real, but negligible. |
| "Leading-wildcard `LIKE '%x%'` search lacks an index" (performance-skill checklist) | **False positive** (as an *index* finding) | No B-tree index can serve `%x%`; the DB agent itself rejected it. The honest fix at scale is full-text search / `simplePaginate`, not an index. |
| "Org dropdown — **High**" (performance agent) vs "**Low**" (DB agent) | **Re-rated Medium** | Trivial at seed size, measurable (151 KB / 28 ms) only at 5,000 orgs. Neither extreme fits. |
| "101 vulnerable dependency advisories" (security agent) | **Exaggerated as a count** | Per-advisory review shows most are unreachable here: Postgres/MySQL-only SQLi, token API guard (no API routes), broadcasting JSONP, commonmark (no Markdown rendering), dev-only phpunit/psysh/yaml. Real but **Medium**, not Critical. |
| "Daily `migrate:fresh --seed` schedule — **High**" (code-review agent) | **Exaggerated → Low** | It only runs if `schedule:run` is wired to cron; the Procfile has no scheduler. It is the upstream demo-reset, intentional for pingcrm.com. Valid only as "needs an environment guard". |
| "User name `max:50` vs `string(25)` column — **Medium**" (code-review agent) | **Exaggerated → Low** | SQLite does not enforce `VARCHAR` length → no error in this project. Becomes a 500 only on MySQL strict mode. |
| "Polyfill `<script>`s are render-blocking" (performance agent) | **False positive** (wording) | Both tags are `defer`; they are obsolete and unpinned (SRI), not render-blocking. |
| "Debug mode / Ignition exposed" (security agent) | **Not an app finding** | `APP_DEBUG=true` is the local `.env` (git-ignored). Valid only as a deployment checklist item. |
| "N+1 queries" (the client's example table lists N+1 as a typical item) | **Not present** | Query log per route: no repeated SQL shapes; contacts list eager-loads `organization`. Reporting N+1 here would be a fabricated finding. |

### 2.3 Priority order

Ordered by **evidence strength first, then impact × likelihood**, then cost to fix:

| Priority | Issue | Severity | Why this position |
|---|---|---|---|
| 1 | S1 Cross-tenant IDOR / account takeover | Critical | Reproduced end-to-end; any registered tenant can take over any other tenant |
| 2 | S2 Non-owner privilege escalation | High | Reproduced; insider abuse, compounds S1 |
| 3 | T1 Tests wipe dev DB | High | Reproduced (happened to us); blocks safe testing of every other fix |
| 4 | S3 `Model::unguard()` (mass assignment) | Medium | Latent but one line from exploitable; removes a safety net the fixes rely on |
| 5 | T2 Missing authorization / write-path tests | Medium | Root cause of S1/S2 surviving; needed to keep fixes fixed |
| 6 | D1 Composite indexes for list sorting | Medium | Measured, grows with data, cheap to fix |
| 7 | P1 Unbounded org dropdown | Medium | Measured at scale |
| 8 | S4 Trusted-proxy throttle bypass | Medium | Code-confirmed, depends on deployment topology |
| 9 | S5 Public/unbounded Glide endpoint (500 on missing file) | Medium | Probe-confirmed 500; DoS needs scale |
| 10 | S6 Weak password rules | Medium | Probe-confirmed |
| 11 | S7 Dependency advisories | Medium | Mostly unreachable; needs an upgrade project |
| 12 | T3 Inertia error handling | Medium | UX/robustness |
| 13 | C1 Duplicated validation (Form Requests) | Medium | Maintainability |
| 14+ | C2–C5, P2–P4, D2–D3 | Low | Hygiene / scale-dependent |

---

## Part 3 — Fixes selected for Task 5

Fixes are applied on branch `fix/audit-top-5` (one commit per fix). Expected results were written **before** changing code:

| Fix | Issue | Category | Expected "after" (measurable) |
|---|---|---|---|
| F1 | S1 Cross-tenant IDOR | Security / Authorization | Probe rows IDOR read/write/delete/takeover: 200/303 → **404**; no side effects |
| F2 | S2 Non-owner privilege escalation | Security / Authorization | Probe rows "non-owner creates owner" / "promotes self": 302/303 → **403**; non-owner stays non-owner |
| F3 | T1 + T2 Test DB isolation + regression tests | Testing & QA | `database.sqlite` SHA-1 unchanged after `php artisan test`; tests 9 → 20+ incl. allowed/denied pairs |
| F4 | S3 `Model::unguard()` → deliberate `$fillable` | Security (Mass Assignment) / Code Review | `Model::isUnguarded()` false; `owner`/`account_id` not mass-assignable; all tests green |
| F5 | D1 + P1 Composite indexes + lean dropdown query | Database / Performance | EXPLAIN: temp B-tree gone; scaled `/contacts` DB ms ↓; dropdown query selects only `id,name` |

Before/after results: see **Part 4** below (added on branch `fix/audit-top-5`).

---

## Part 4 — Fixes applied and before/after comparison (Task 5)

Branch **`fix/audit-top-5`** (branched from `audit`). One commit per fix, plus three follow-up commits that came from re-running the skills on the fixed code:

| Commit | Fix | Files |
|---|---|---|
| `3599805` F3a | Test DB isolated (`sqlite :memory:`) | `phpunit.xml` |
| `940e3cd` F1 | Route-model binding scoped to the user's account (shared trait replaces 3 duplicated methods) | `app/Models/Concerns/ResolvesRouteBindingWithinAccount.php`, `Contact.php`, `Organization.php`, `User.php` |
| `9d9b481` F2 | `UserPolicy`: owner-only user management, owner flag only by owners, no self-delete | `app/Policies/UserPolicy.php`, `UsersController.php` |
| `f08c9f8` F4 | `Model::unguard()` removed; deliberate `$fillable`; `owner`/`account_id` never mass assignable | `AppServiceProvider.php`, all 4 models, `UsersController.php` |
| `208c5cf` F5 | Composite indexes for list sorting; dropdown selects `id,name`; `with('organization:id,name')` | new migration, `ContactsController.php` |
| `ba90d72` F2b | *From re-audit:* owners cannot demote themselves (a sole owner could lock the account) | `UserPolicy.php` |
| `43bc399` F3b | *From re-audit:* `TestCase` refuses non-test DBs; list/dropdown + cross-tenant `organization_id` tests; MySQL-safe query test | `tests/` |
| `d0d98a9` F5b | *From re-audit:* dropdown built from plain rows (`toBase()`), no model per organization | `ContactsController.php` |

New regression tests: `TenantIsolationTest` (17), `UserManagementAuthorizationTest` (11), `MassAssignmentTest` (5), `ListQueryPerformanceTest` (3). Each was run against the **old** code as well: the denied/after cases fail there and pass on the fix branch (the few that pass on old code are the "allowed" cases and the latent mass-assignment case — expected).

### 4.1 Before vs after

![Before vs after comparison](images/before-after.png)

*Measured with the same, unchanged scripts before and after ([`evidence/before/bench.php`](evidence/before/bench.php), [`evidence/before/probe.php`](evidence/before/probe.php)) on fresh copies of the same database. Chart source: [`evidence/after/make_chart.py`](evidence/after/make_chart.py).*

| Fix | Metric | Before (`audit`) | After (`fix/audit-top-5`) | Result |
|---|---|---|---|---|
| F1 | Evil-Corp owner → `GET /contacts/1/edit` | **200** (PII returned) | **404** | ✅ |
| F1 | → `PUT /contacts/1` (rename) | 303, renamed to `PWNED` | **404**, unchanged | ✅ |
| F1 | → `DELETE /organizations/{acme}` | 303, soft-deleted | **404**, untouched | ✅ |
| F1 | → `GET /users/1/edit` | 200 | **404** | ✅ |
| F1 | → `PUT /users/1` with new password | 303, **attacker logs in as John** | **404**, password unchanged | ✅ |
| F2 | Non-owner → `POST /users` (owner=1) | 302, owner created | **403** | ✅ |
| F2 | Non-owner → `PUT /users/{self}` (owner=1) | 303, **became owner** | **403**, still non-owner | ✅ |
| F2b | Sole owner → demote self | 302, account left with 0 owners *(found by re-audit)* | **403** | ✅ |
| F3 | `php artisan test` effect on dev DB | **DB wiped** (seed data lost) | SHA-1 `0701d78e…` unchanged | ✅ |
| F3 | Exported `DB_DATABASE=<real file>` + tests | DB wiped | **Refused** by `TestCase` guard, file unchanged | ✅ |
| F3 | Test suite | 9 tests / 176 assertions, 2 of 27 routes | **45 tests / 282 assertions**, 18+ of 27 routes; allowed+denied pairs | ✅ |
| F4 | `Model::isUnguarded()` | `true` | `false` | ✅ |
| F4 | `new User(['owner'=>true,'account_id'=>999])` | both set | both ignored | ✅ |
| F5 | Contacts list plan (50k contacts) | `SEARCH …account_id_index` + **`USE TEMP B-TREE FOR ORDER BY`** | `SEARCH contacts_account_name_index` (no sort) | ✅ |
| F5 | Contacts page SQL (50k) | 4.84 ms | **0.14 ms** (35×) | ✅ |
| F5 | `/contacts` p50 response (50k) | 7.35 ms (DB 6.39) | **3.84 ms** (DB 2.75) | ✅ |
| F5b | `/contacts/create` p50 response (5k orgs) | 28.43 ms, peak 40 MB | **3.71 ms**, peak 32 MB | ✅ |
| F5 | Contacts **search with no match** (SQL, 50k) | 17.4 ms | **32.1 ms** | ⚠️ regression (see 4.3) |
| F5 | Contacts search, common term (SQL, 50k) | 16.8 ms | 5.0 ms | ✅ |
| — | Seed-size pages (100 rows) | 0.5–1.3 ms | 0.5–1.1 ms | no change (expected) |
| — | Queries per page / N+1 | 1–4, no repeats | 1–4, no repeats | unchanged |
| — | PHPStan (project level 1) | No errors | No errors | unchanged |

Raw outputs: [`evidence/before/`](evidence/before/) vs [`evidence/after/`](evidence/after/) (`benchmark.md`, `*-probe.md`, `explain.md`, `tests.txt`, `search-check.txt`).
App still works end-to-end for the owner after the fixes: [screenshots/02-after-fix-contact-edit.jpg](screenshots/02-after-fix-contact-edit.jpg), [screenshots/03-after-fix-users.jpg](screenshots/03-after-fix-users.jpg).

### 4.2 Re-running the skills on the fixed code

The same skills were run again by fresh read-only agents, briefed to **try to reproduce** each original finding (and look for bypasses) — not to confirm the fix.

| Skill | Original finding | Reproduced after fix? | Notes |
|---|---|---|---|
| `laravel-security` | S1 cross-tenant IDOR | **No** — 24/24 cross-tenant requests → 404 | Tried `1 OR 1=1`, `01`, `1.0`, trashed records, restore routes, guests |
| `laravel-security` | S2 privilege escalation | **No** — all → 403 | Owner flag as `1/true/"on"/"yes"/["1"]`, JSON, `_method` spoofing, query vs body |
| `laravel-security` | S3 mass assignment | **No** | `account_id` injected into contact/org/user writes → ignored |
| `laravel-security` | *New:* sole owner can self-demote → lock-out | Found → **fixed in F2b** | |
| `laravel-testing` | T1 tests wipe DB | **No** with defaults; **yes** with exported `DB_DATABASE` or cached config | → **fixed in F3b** (guard) |
| `laravel-testing` | T2 thin suite | **Partly** — list/dropdown unscoping mutations survived; query test SQLite-only (CI is MySQL) | → **fixed in F3b** |
| `eloquent-performance` | D1 temp-B-tree sorting | **No** (index used) | Contacts search regression found (4.3) |
| `laravel-performance-audit` | P1 dropdown | **Partly** — DB cheaper, but response time unchanged (cost was model hydration) | → **fixed in F5b** (28 → 3.7 ms); payload still 151 KB |
| `eloquent-performance` | N+1 | Still none | |

### 4.3 Honest limitations / residual items

- **Search trade-off (F5):** with the new `(account_id,last_name,first_name)` index SQLite walks the index in sort order for searches too; a rare/no-match search over 50k contacts went 17 → 32 ms while common-term searches got faster (17 → 5 ms) and the plain list got 35× faster. Leading-wildcard `LIKE` cannot be indexed either way; the real fix is full-text search (SQLite FTS5 / Scout). Plans differ on MySQL/Postgres — re-check there.
- **Dropdown payload:** still 151 KB at 5,000 organizations (it is the list itself). Follow-up: async type-ahead organization search.
- **Pagination `count(*)`** still scans the account's rows (~2.7 ms at 50k); `simplePaginate()` or a covering index with `deleted_at` would remove it.
- `organizations_account_id_index` is now redundant (keep `contacts_account_id_index` — the count query needs it).
- **Not fixed (out of the 5):** S4 trusted proxies `'*'`, S5 public/unbounded Glide endpoint (500 on missing file), S6 password policy, S7 dependency advisories (`composer update`), T3 Inertia error pages, C1 Form Requests. UI still shows "Create User" to non-owners (server now returns 403).
