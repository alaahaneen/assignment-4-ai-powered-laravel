---
name: laravel-performance-audit
description: "Runtime performance audit for a Laravel app — response time per route, query count per request, caching posture (config/route/view/query cache), and resource consumption (memory, payload size, asset weight). Use when auditing an app's speed or resource use, before/after a performance fix, or when asked for a performance report. Read-only: measures and reports; never edits application code."
---

# Laravel Performance Audit

Measure, don't guess. Every finding carries a number with units (ms, queries, KB, MB) and the exact route/file:line that causes it. A finding without a measurement is marked **Suspected**.

Database-specific depth (EXPLAIN, N+1 recipes, indexing) lives in the `eloquent-performance` skill — this skill covers the request as a whole.

## Ground rules

- **Read-only.** Never edit `app/`, `routes/`, `config/`, `resources/`, `database/`. Measurement scripts go in a scratch directory outside the repo.
- Local or dedicated staging only. Never load-test a shared or production host.
- Same data volume before and after. Record the seed (row counts per table) with every measurement.
- Report p50 and max over ≥ 5 warm runs; discard the first (cold) run and say so.

## 1. Inventory (static)

1. `php artisan route:list` — every GET route behind `auth` is a candidate.
2. For each controller action, read the query it builds: pagination present? `select()` narrowed? relations eager-loaded? `->get()` on an unbounded table? work done in PHP that the DB could do (`->get()->count()`, `->get()->filter()`)?
3. Payload shape: Inertia/JSON props — does the action send whole models (`toArray()` of every column) or only the fields the page renders? Is anything sent that the page never uses?
4. Front-end assets: `public/build/manifest.json` — size of each entry chunk; is code-splitting in place?

## 2. Measure (dynamic)

**Query count + DB time per request** — boot the app in a scratch script, authenticate a seeded user, and wrap the request with a listener (no app code change):

```php
DB::listen(fn ($q) => $GLOBALS['q'][] = [$q->sql, $q->time]);
$response = $kernel->handle(Request::create('/contacts', 'GET'));
// report: count($GLOBALS['q']), array_sum(times), duplicated SQL shapes
```

Flag: > 10 queries on a list page, any SQL shape repeated per row (N+1), any query > 50 ms at seed volume.

**Wall-clock response time** — `curl -s -o /dev/null -w '%{http_code} %{time_total} %{size_download}\n'` with an authenticated cookie jar, 5+ runs per route. Note the server used (`php artisan serve` is single-threaded and slower than FPM — compare like with like).

**Memory** — `memory_get_peak_usage(true)` in the scratch harness per route.

**Payload** — `size_download` above; for Inertia, the `data-page` JSON size.

## 3. Caching posture

| Check | How | Flag when |
|---|---|---|
| Config cache | `bootstrap/cache/config.php` exists in deploy docs/Procfile? | Not part of deploy (`php artisan optimize`) |
| Route / view / event cache | same | Not part of deploy |
| Cache store | `config('cache.default')` | `array`/`file` for multi-server production |
| Query/result caching | grep `Cache::` | Expensive, rarely-changing reads (dashboards, counts, dropdown lists) recomputed per request |
| HTTP caching of static assets | `public/build/*` hashed filenames | Missing hashing / long-cache headers |
| Image / derived files | e.g. Glide cache dir | Derived images regenerated per request |

Every proposed cache states **key, TTL, invalidation trigger** — no invalidation story, no cache.

## 4. Resource consumption

- Unbounded result sets loaded into memory (`->get()` / `->all()` on tables that grow) → paginate, `chunkById()`, `lazy()`.
- Dropdown/select lists that load *every* row of a growing table on every create/edit page.
- Large files read whole into memory; image processing on the request thread.
- Session / cache driver doing disk I/O per request (`file`) — note, don't over-weight for single-server.

## Finding format

| Issue | File & Line | Severity | Measurement | Suggested Solution |
|---|---|---|---|---|

Severity: **High** = grows with data and degrades every request on a hot page; **Medium** = bounded but wasteful, or deploy-config gap; **Low** = micro-optimisation. Order by severity, then by measured cost. End with a **Baseline table** (route → status, p50 ms, queries, DB ms, peak MB, KB) so a later run can show before/after.
