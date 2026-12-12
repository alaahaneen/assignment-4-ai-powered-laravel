# Database Report

> File paths in this report are relative to the Laravel root — `app/` in this repository (e.g. `app/Models/Contact.php` → `app/app/Models/Contact.php`).

> These are the **baseline (pre-fix)** audit results. Validation, prioritisation, the 5 fixes and the before/after re-audit are in [IMPROVEMENTS.md](IMPROVEMENTS.md).

**Skill:** [`eloquent-performance`](../.claude/skills/eloquent-performance/SKILL.md) · **Scope:** N+1 queries, Indexing, Eloquent queries
**Target:** `audit` branch (unchanged) · **DB:** SQLite · **Mode:** read-only agent (query log per route, `EXPLAIN QUERY PLAN`, scratch copies up to 200k rows) + manual verification

## Summary

- **N+1: none.** Every route runs 1–4 application queries (+1 session-auth query) with no repeated SQL shape. The contacts list eager-loads `organization` with one `whereIn`.
- **Indexing: list sorting is not index-served.** Only single-column `account_id` indexes exist, so every list page sorts the whole account in a temp B-tree before `LIMIT 10`.
- **Eloquent query quality:** a few `select *` over-fetches and two unbounded lists.

## Query plans (baseline, scaled copy 5,000 orgs / 50,000 contacts)

```
-- contacts index page
SEARCH contacts USING INDEX contacts_account_id_index (account_id=?)
USE TEMP B-TREE FOR ORDER BY
-- organizations index page / dropdown
SEARCH organizations USING INDEX organizations_account_id_index (account_id=?)
USE TEMP B-TREE FOR ORDER BY
```
([`evidence/before/explain.md`](evidence/before/explain.md))

## Per-route measurements (seed data, includes the session-auth query)

| Route | Queries | DB ms | Repeated shapes |
|---|---|---|---|
| `/` | 2 | 0.09 | none |
| `/organizations` | 4 | 0.16 | none |
| `/contacts` | 5 | 0.15 | none (orgs via one `IN (...)`) |
| `/users` | 3 | 0.06 | none |
| `/organizations/1/edit` | 4 | 0.08 | none |
| `/contacts/1/edit` | 4 | 0.18 | none |
| `/users/1/edit` | 3 | 0.04 | none |
| `/contacts?search=a` | 5 | 0.23 | none |
| `/organizations?trashed=with` | 4 | 0.08 | none |

## Findings

| # | Issue | File & Line | Severity | Evidence | Suggested Solution |
|---|---|---|---|---|---|
| D1a | Contacts list sorted via temp B-tree (no composite index) | `app/Models/Contact.php:32` (`orderByName`), `ContactsController.php:22-24`, `database/migrations/2020_01_01_000006_create_contacts_table.php:16` | **Medium** (at scale) | 200k contacts: page query **12.97 ms → 0.06 ms** with `(account_id,last_name,first_name)` (scratch copy) | Migration: `$table->index(['account_id','last_name','first_name'])` |
| D1b | Organizations list + dropdown sorted via temp B-tree | `OrganizationsController.php:20-22`, `ContactsController.php:42, 89`, `..._create_organizations_table.php:16` | **Medium** (at scale) | 50k orgs: **2.89 ms → 0.03 ms** with `(account_id,name)` | `$table->index(['account_id','name'])` |
| D4 | Contacts search: 4 leading-wildcard `LIKE`s OR'ed + correlated `EXISTS`; `paginate()` repeats the predicate for `count(*)` | `app/Models/Contact.php:39-43` (also `Organization.php:28`, `User.php:93-95`) | **Low** | 200k rows: `count(*)` 84 ms (full scan of the account); the `EXISTS` is a PK lookup | Composite index fixes the page query; for `count(*)` at scale use FTS5/Scout or `simplePaginate()`. *Not* an index problem (see validation). |
| D5 | Org edit sorts its contacts via temp B-tree | `OrganizationsController.php:71` | **Low** | small per-org sets | Optional `(organization_id,last_name,first_name)` |
| D2a | Eager-loads full organization rows to render `name` | `ContactsController.php:21` (used at `:32`) | **Low** | `select * from organizations where id in (...)` | `with('organization:id,name')` |
| D2b | Dropdown `select *` then `->only('id','name')`; unbounded | `ContactsController.php:40-45, 88-92` | **Low** (DB) / Medium (payload, see PERFORMANCE P1) | hydrates every column | `get(['id','name'])` |
| D2c | Org edit loads full contact rows | `OrganizationsController.php:71` | **Low** | `select *` | `get(['id','first_name','last_name','city','phone'])` |
| D2d | Users index unpaginated, `select *` (incl. password hash, then dropped) | `UsersController.php:22-25` | **Low** | 6 rows | `paginate()` + column list |
| D3 | No lazy-loading guard for future N+1 | `app/Providers/AppServiceProvider.php:34` | **Low** | `boot()` empty | `Model::preventLazyLoading(! app()->isProduction())` |

## Checked and OK
- Eager loading on the only list that shows a relation (`/contacts`).
- `Auth::user()->account` is resolved once per request and reused (relation cache).
- FK filters use indexes: `contacts.account_id`, `contacts.organization_id`, `organizations.account_id`, `users.account_id`; `users.email` unique.
- Pagination `count(*)` on unfiltered lists is index-only on `account_id`.
- `trashed` filters change the plan correctly with no extra queries; indexing `deleted_at` is unnecessary.
- `automaticallyEagerLoadRelationships()` is Laravel 13-only — not applicable.
