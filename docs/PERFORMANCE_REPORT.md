# Performance Report

> File paths in this report are relative to the Laravel root — `app/` in this repository (e.g. `app/Models/Contact.php` → `app/app/Models/Contact.php`).

> These are the **baseline (pre-fix)** audit results. Validation, prioritisation, the 5 fixes and the before/after re-audit are in [IMPROVEMENTS.md](IMPROVEMENTS.md).

**Skill:** [`laravel-performance-audit`](../.claude/skills/laravel-performance-audit/SKILL.md) · **Scope:** Response time, Caching, Resource consumption
**Target:** `audit` branch (unchanged) · **Mode:** read-only agent (static) + in-process benchmark harness

## How it was measured

[`evidence/before/bench.php`](evidence/before/bench.php) boots the app in-process against a **copy** of the database, authenticates the seeded owner, and sends Inertia (XHR) GET requests through the real HTTP kernel. 7 runs per route; the first (cold) run is discarded; p50 and max of the remaining 6 are reported. Query counts exclude the per-request session-auth `users` lookup (the harness sets the user directly).

Two datasets:
- **seed** — the project seeder: 1 account, 6 users, 100 organizations, 100 contacts.
- **scaled** — seed + 4,900 organizations + 49,900 contacts (5,000 / 50,000), to expose costs that grow with data.

## Baseline

### Seed data (peak memory 24 MB)

| Route | Status | p50 ms | max ms | Queries | DB ms | Max repeated SQL | Payload KB |
|---|---|---|---|---|---|---|---|
| `/` | 200 | 0.5 | 0.58 | 1 | 0.01 | 1 | 0.3 |
| `/organizations` | 200 | 0.81 | 1.33 | 3 | 0.06 | 1 | 2.6 |
| `/organizations?search=a` | 200 | 0.79 | 0.85 | 3 | 0.07 | 1 | 2.5 |
| `/organizations/1/edit` | 200 | 0.7 | 0.74 | 3 | 0.04 | 1 | 0.7 |
| `/organizations/create` | 200 | 0.51 | 0.53 | 1 | 0.01 | 1 | 0.4 |
| `/contacts` | 200 | 0.95 | 1 | 4 | 0.09 | 1 | 2.9 |
| `/contacts?search=a` | 200 | 1.13 | 1.23 | 4 | 0.12 | 1 | 3.1 |
| `/contacts/1/edit` | 200 | 1.26 | 1.45 | 3 | 0.13 | 1 | 4.3 |
| `/contacts/create` | 200 | 1.12 | 1.15 | 2 | 0.12 | 1 | 4 |
| `/users` | 200 | 0.66 | 0.71 | 2 | 0.03 | 1 | 1.1 |
| `/users/1/edit` | 200 | 0.6 | 0.61 | 2 | 0.02 | 1 | 0.5 |
| `/reports` | 200 | 0.51 | 0.54 | 1 | 0.01 | 1 | 0.3 |

### Scaled data (peak memory 40 MB)

| Route | Status | p50 ms | max ms | Queries | DB ms | Max repeated SQL | Payload KB |
|---|---|---|---|---|---|---|---|
| `/organizations` | 200 | 1.22 | 1.27 | 3 | 0.48 | 1 | 2.8 |
| `/contacts` | 200 | 7.35 | 7.64 | 4 | 6.39 | 1 | 3.2 |
| `/contacts?search=a` | 200 | 11.37 | 12.08 | 4 | 10.15 | 1 | 3.3 |
| `/contacts/1/edit` | 200 | **28.41** | 29.1 | 3 | 5 | 1 | **151.7** |
| `/contacts/create` | 200 | **28.43** | 29.65 | 2 | 4.96 | 1 | **151.5** |
| (other routes unchanged from seed) | | | | | | | |

Full output: [`evidence/before/benchmark.md`](evidence/before/benchmark.md) (a second run is included there; absolute times vary ±20 % between runs, the ratios do not).

**Reading:** with seed data every page answers in ~1 ms. Two things grow with data: the **contact create/edit pages** (dropdown with every organization: 151 KB / 28 ms at 5,000 orgs) and the **contacts list** (unindexed sort: 6.4 ms DB at 50,000 contacts).

## Findings

| # | Issue | File & Line | Severity | Measurement / Evidence | Suggested Solution |
|---|---|---|---|---|---|
| P1 | Contact create/edit load **all** organizations (`select *`, unbounded) for the dropdown | `app/Http/Controllers/ContactsController.php:40-45, 88-92` | **Medium** | 100 orgs → 4 KB; 5,000 orgs → 151 KB, 28 ms (≈30× the list page) | `get(['id','name'])` now; async search-select endpoint (limit 20) as accounts grow; optional cache `acct:{id}:org-options` invalidated on Organization events |
| P5 | Contacts list sort not index-served (see DATABASE_REPORT D1) | `app/Models/Contact.php:32` | **Medium** (at scale) | 6.4 ms DB at 50k contacts, temp B-tree | Composite index |
| P2 | No `php artisan optimize` in deploy; deploy hook re-seeds DB | `Procfile:1`; `composer.json:57-58` | **Low** | `artisan about`: Config / Events / Routes **NOT CACHED** | `php artisan optimize` in deploy; `migrate --force` in release phase |
| P3 | Every page bundled eagerly → one 279 KB JS chunk (94 KB gzip) incl. on Login | `resources/js/app.js:7` (`import.meta.glob(..., { eager: true })`) | **Low** | `public/build/manifest.json` single entry | Lazy page imports; optional `manualChunks` for vendor |
| C2 | Users index unpaginated | `UsersController.php:22-26` | **Low** | 6 rows today, linear growth | `paginate(10)` |
| D2 | Organization edit loads all of its contacts, `select *` | `OrganizationsController.php:71` | **Low** | ≤ 6 rows at seed | Column list + limit |
| P4 | SSR enabled with no SSR process → failed local connection per full page load | `config/inertia.php:21`; `Procfile:1` | **Low** | Measured **0.27 ms** per attempt | Disable SSR or run `inertia:start-ssr` |
| P6 | Obsolete polyfill scripts (2 cross-origin requests on first load) | `resources/views/app.blade.php:9, 12` | **Low** | `defer` (not render-blocking) | Remove |
| P7 | Glide server constructed per request; unbounded derivative sizes | `ImagesController.php:14-21` | **Low** (no photos in seed) | Any `w/h` accepted | `max_image_size`, presets/signing, bind server in a provider |
| P8 | `auth` shared prop sends unused `email`/`owner` | `HandleInertiaRequests.php:37-51` | **Low** | Few bytes | Trim |

## Caching posture

| Check | State | Flag |
|---|---|---|
| Config / Route / Event cache | Not cached, not in deploy | P2 |
| View cache | Compiled on demand | OK |
| Cache store | `file` | OK for single server |
| Session driver | `file` | OK locally; ephemeral on Heroku dynos |
| Query / result caching | None (`Cache::` not used) | Candidate: org dropdown |
| Static assets | Hashed filenames (`app-Gj1fQ_90.js`) | OK; add long `Cache-Control` at web server |
| Glide derived images | Disk cache, `max-age=31536000` | OK (unbounded) |

## Checked and OK
- **No N+1**: no SQL shape repeats within a request (column *Max repeated SQL* = 1 everywhere).
- Contacts/Organizations lists paginate (10) and send only the fields rendered.
- Shared Inertia props are lazy closures; Dashboard/Reports run no app queries.
- lodash imported per function; composer `optimize-autoloader: true`.
