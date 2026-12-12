# Code Review & Architecture Report

> File paths in this report are relative to the Laravel root — `app/` in this repository (e.g. `app/Models/Contact.php` → `app/app/Models/Contact.php`).

> These are the **baseline (pre-fix)** audit results. Validation, prioritisation, the 5 fixes and the before/after re-audit are in [IMPROVEMENTS.md](IMPROVEMENTS.md).

**Skill:** [`laravel-conventions`](../.claude/skills/laravel-conventions/SKILL.md) (+ [`reference/antipatterns.md`](../.claude/skills/laravel-conventions/reference/antipatterns.md)) · **Scope:** Clean Code, SOLID, Laravel Best Practices
**Target:** `audit` branch (unchanged) · **Mode:** read-only agent + manual verification · **Static analysis:** Larastan

Judged proportionally: PingCRM is a deliberately small demo; Laravel 13-only primitives (`#[Authorize]`, `#[Middleware]`) are not expected in a Laravel 11 app.

## Static analysis

| Run | Result |
|---|---|
| `vendor/bin/phpstan analyse` (project config, **level 1**) | `[OK] No errors` |
| `--level=5 --memory-limit=1G` | **1 error** — `UsersController.php:26`: `Collection::transform()` callback returns `array`, expects `User` (same root cause as C2) |

Level 1 is very low; raising it gradually to 5+ is recommended.

## Findings

| # | Issue | File & Line | Severity | Principle violated | Suggested Solution |
|---|---|---|---|---|---|
| C0 | No authorization layer: no Policies, no Gates; route bindings unscoped → cross-tenant access (see SECURITY S1/S2) | `app/Models/*.php` `resolveRouteBinding`; all CRUD controllers | **High** | Laravel authorization conventions; least privilege | Policies + `$this->authorize()` (base `Controller` already uses `AuthorizesRequests`) |
| C6 | `Model::unguard()` globally; `User::$fillable` lists non-existent `name` | `AppServiceProvider.php:28`; `User.php:22-26` | **High** (convention) / Medium (risk) | Skill non-negotiable: "`$fillable` set deliberately" | Remove; deliberate `$fillable` |
| C1 | Validation rules inlined and duplicated between `store` and `update` (3 controllers); scoped `organization_id` rule written twice in two styles | `ContactsController.php:52-65 / 99-113`; `OrganizationsController.php:42-51 / 79-88`; `UsersController.php:44-51 / 86-93` | **Medium** | DRY; SRP; Form Requests | `Store/Update{Contact,Organization,User}Request` |
| C3 | Validation limits don't match schema (`max:50` vs `string(25)`) | `UsersController.php:45-46, 87-88` vs users migration `:17-18` | **Low** (SQLite) | Single source of truth | `max:25` or widen columns |
| C7 | Password handling fights the framework (`needsRehash` mutator, `nullable` password) | `User.php:66-69`; `UsersController.php:48, 90` | **Medium** | Use framework primitives | `'password' => 'hashed'` cast; `Password::defaults()` |
| C8 | Custom `TrustProxies` class trusting `'*'` + `replace()` | `app/Http/Middleware/TrustProxies.php:15`; `bootstrap/app.php:25` | **Medium** | Laravel 11 conventions | `$middleware->trustProxies(at: [...])` |
| C9 | Image controller: untyped `$path`, no return type, Glide server built inline | `ImagesController.php:12, 21` | **Medium** | Types; SRP | Typed signature; bind Glide server in a provider |
| C2 | Users index `->get()->transform()` while other lists paginate | `UsersController.php:25-26` | **Medium** | Consistency | `paginate(10)->withQueryString()->through()` |
| C10 | Demo-user guard: hard-coded email + env check, repeated, missing on `restore()` | `User.php:73`; `UsersController.php:82, 110` | **Medium** | Magic strings; DRY | Move into `UserPolicy`; email to config |
| C4 | Daily `migrate:fresh --seed --force` without environment guard | `routes/console.php:6` | **Low** (no scheduler deployed) | Skill antipattern "migrate:fresh near production" | `->environments(['demo'])` |
| C5 | Duplicated model logic: trashed filter ×3, `resolveRouteBinding` ×3, `name`/`orderByName` ×2 | `Contact.php:46-52`, `Organization.php:29-35`, `User.php:99-105` | **Low** | DRY | Traits `FiltersTrashed`, `HasFullName` |
| C11 | Legacy `get…Attribute` accessors; untyped scopes; `switch` without default; magic `'user'/'owner'` | `User.php:61-89`; `Contact.php:25-35`; `Organization.php:25` | **Low** | Types; clean code | `Attribute::make()`, typed scopes, `match`/enum |
| C12 | Routes repeat `->middleware('auth')` ~30× instead of a group/resources; `logout` lacks `auth`; stale comment | `routes/web.php:12-136` | **Low** | DRY; routing conventions | `Route::middleware('auth')->group()` + `Route::resource()` |
| C13 | Dead code: API limiter + `throttleApi()` without API routes, `HOME` constant, empty `withProviders()`, no-op `version()` override, unused Sanctum | `AppServiceProvider.php:21, 36, 41-47`; `bootstrap/app.php:9, 23`; `HandleInertiaRequests.php:24-27`; `User.php:15` | **Low** | YAGNI | Remove |
| C14 | Mixed request styles: static `Request` facade in CRUD controllers vs injected requests in auth controller | `ContactsController.php:9` etc. vs `Auth/AuthenticatedSessionController.php:27` | **Low** | Consistency | Inject Form Requests |
| C15 | `UsersController::update` issues up to 3 `update()` queries | `UsersController.php:95-103` | **Low** | Clean code | Build one attribute array |
| C16 | No `declare(strict_types=1)` | all `app/**` | **Low** | Skill non-negotiable | Add as files are touched |

## Checked and OK
- `env()` only inside `config/*.php`; no `dd()`/`dump()`/`ray()`.
- `LoginRequest` is a proper Form Request with rate limiting; session regenerate/invalidate correct.
- Laravel 11 structure: `bootstrap/app.php` middleware/exception config, schedule in `routes/console.php`, no legacy Kernels.
- Controllers are thin; no business logic warranting Actions/Services yet.
- Creates go through `Auth::user()->account->…()->create()`, so `account_id` is always set by the relationship.
