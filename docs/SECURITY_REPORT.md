# Security Report

> File paths in this report are relative to the Laravel root — `app/` in this repository (e.g. `app/Models/Contact.php` → `app/app/Models/Contact.php`).

> These are the **baseline (pre-fix)** audit results. Validation, prioritisation, the 5 fixes and the before/after re-audit are in [IMPROVEMENTS.md](IMPROVEMENTS.md).

**Skill:** [`laravel-security`](../.claude/skills/laravel-security/SKILL.md) · **Scope:** SQL Injection, XSS, CSRF, Authorization, Mass Assignment (+ auth/session, uploads, dependencies)
**Target:** `audit` branch (unchanged upstream PingCRM, Laravel 11.41.3) · **Mode:** read-only agent + manual verification + HTTP probes against a *copy* of the DB

Probe script: [`evidence/before/probe.php`](evidence/before/probe.php) — boots the real HTTP kernel (session + CSRF middleware active), adds a second tenant "Evil Corp" to a DB copy, then acts as different users.

## Probe results (baseline)

| Probe | Method | URI | HTTP status |
|---|---|---|---|
| IDOR read: Evil owner opens Acme contact edit page | GET | `/contacts/1/edit` | 200 |
| IDOR write: Evil owner renames Acme contact | PUT | `/contacts/1` | 303 |
| IDOR delete: Evil owner deletes Acme organization | DELETE | `/organizations/1` | 303 |
| IDOR: Evil owner edits Acme owner account (John) | GET | `/users/1/edit` | 200 |
| Takeover: Evil owner resets Acme owner (John) password | PUT | `/users/1` | 303 |
| Privilege: non-owner Acme user creates an owner user | POST | `/users` | 302 |
| Privilege: non-owner Acme user promotes self to owner | PUT | `/users/8` | 303 |
| Image endpoint without login | GET | `/img/users/none.jpg` | 500 |
| CSRF: POST /contacts with no token | POST | `/contacts` | 419 |

Side effects observed: contact renamed `Tina → PWNED`; Acme org soft-deleted by attacker: **YES**; non-owner became owner: **YES**; attacker can log in as John with the new password: **YES**.

## Findings

| # | Issue | File & Line | Severity | OWASP / CWE | Exploit path / evidence | Suggested Solution |
|---|---|---|---|---|---|---|
| S1 | Cross-tenant IDOR → account takeover (users, contacts, organizations) | `app/Models/User.php:51-54`, `Contact.php:15-18`, `Organization.php:15-18`; `UsersController.php:65-124`, `ContactsController.php:71-131`, `OrganizationsController.php:57-106`; `routes/web.php:56-130` | **Critical** | A01 Broken Access Control · CWE-639, CWE-862 | `PUT /users/{id}` (`auth` only) → `User::resolveRouteBinding` = `where('id',$v)->withTrashed()->firstOrFail()` (no `account_id`) → `UsersController:95,101-103` overwrite email/owner/password → attacker logs in as victim. Sequential IDs → full enumeration. | Scope bindings by `Auth::user()->account_id`; Policies (`view/update/delete/restore`) |
| S2 | Vertical privilege escalation — `owner` flag writable by any user, user management open to non-owners | `UsersController.php:49, 58, 91, 95, 108-124`; menu `resources/js/Shared/Layout.vue:37` | **High** | A01 · CWE-269, CWE-915 | Non-owner `PUT /users/{self}` `owner=1` → promoted; `POST /users` `owner=1` → new owner | `UserPolicy`: create/delete/restore owner-only; `owner` changeable only by owners |
| S3 | Global `Model::unguard()` — mass-assignment protection off app-wide; dead/wrong `User::$fillable` | `app/Providers/AppServiceProvider.php:28`; `app/Models/User.php:22-26` | **Medium** (latent) | A08 · CWE-915 | Not exploitable today (only `validate()` output reaches `create/update`); first `create($request->all())` would allow `account_id`/`owner` injection | Remove `unguard()`; deliberate `$fillable`; `owner`/`account_id` set explicitly |
| S4 | Login throttle bypass via spoofed `X-Forwarded-For` | `app/Http/Middleware/TrustProxies.php:15` (`'*'`); `LoginRequest.php:62, 83` | **Medium** | A07 · CWE-348, CWE-307 | Throttle key `email|ip`; rotating XFF every 5 tries = unlimited guesses | Trust real proxy CIDRs only; add a per-email limiter |
| S5 | Glide endpoint public, unsigned, unbounded; 500 on missing file | `routes/web.php:140-142`; `ImagesController.php:14-21` | **Medium** | A01/A04 · CWE-770, CWE-284 | `GET /img/...?w=8000&h=8000` without session → GD work + new cache file per param combo; probe: 500 for missing file | `auth` + `throttle`; signed URLs (`SignatureFactory`); `max_image_size`; 404 on `FileNotFoundException` |
| S6 | No password policy; empty passwords; mutator stores pre-hashed input verbatim | `UsersController.php:48, 90`; `User.php:66-69` | **Medium** | A07 · CWE-521 | `POST /users` without password → user created (testing agent probe) | `['required', Password::defaults()]`; `'password' => 'hashed'` cast |
| S7 | 101 advisories in locked deps (laravel/framework 37, league/commonmark 17, guzzle 14, symfony/*…) | `composer.lock` | **Medium** | A06 · CWE-1395 | `composer audit` ([JSON](evidence/before/composer-audit-before.json)); most not reachable (see below) | `composer update`; plan move to a supported Laravel major |
| S8 | Image upload accepts SVG, no size limit | `UsersController.php:50, 92` | **Low** | CWE-434, CWE-400 | `image` rule allows SVG in L11; served only via Glide (re-encodes rasters) | `mimes:jpg,jpeg,png,webp` + `max:2048` |
| S9 | Third-party polyfill scripts without SRI, no CSP | `resources/views/app.blade.php:9, 12` | **Low** | A08 · CWE-829 | cdnjs, unpinned integrity | Remove (obsolete) or self-host |
| S10 | Session cookie `secure` not forced | effective `session.secure = null` | **Low** | A05 · CWE-614 | — | `SESSION_SECURE_COOKIE=true` in production |
| S11 | No audit trail of state changes (who deleted/changed owner/password) | all controllers | **Low** | A09 · CWE-778 | — | Model events / activity log |
| S12 | Debug mode in local `.env` (`APP_DEBUG=true`), Ignition routes registered | `.env` (git-ignored) | **Info** | A05 | Local only | Production env checklist |

### Suspected (not confirmed)
- `laravel/framework` CVE-2026-142612 (DoS via crafted JSON body) — Inertia posts JSON to unauthenticated `POST /login`; likely reachable, needs trace of affected code path.
- `symfony/http-foundation` CVE-2026-108082 (ReDoS in `HeaderUtils::split()` via `Cache-Control`).
- Host-header / `X-Forwarded-Host` injection into generated URLs (pagination links, image URLs) because all proxies are trusted.

## Checked and OK (the client's five check items)

| Check | Result | Evidence |
|---|---|---|
| **SQL Injection** | ✅ None | No `DB::raw`/`whereRaw`/`selectRaw`; `LIKE` searches use bindings (`Contact.php:39-43`, `Organization.php:28`, `User.php:93-95`); `trashed`/`role` allow-listed; no user-controlled `orderBy` |
| **XSS** | ✅ None | No `{!! !!}`; the only `v-html` (`Shared/Pagination.vue:5-6`) renders paginator labels, not user input; Vue escapes `{{ }}` |
| **CSRF** | ✅ Protected | `ValidateCsrfToken` in `web` group, no exceptions; probe POST without token → **419**; logout is `DELETE`; `same_site=lax` |
| **Authorization** | ❌ Broken | S1, S2 (no Policy/Gate anywhere) |
| **Mass Assignment** | ⚠️ Latent | S3 (`unguard()`), S2 (privileged `owner` accepted from request) |

Also OK: session regenerated on login / invalidated on logout; soft-deleted users cannot log in; uploads stored with `hashName()` on a non-public disk; Glide `../` traversal blocked by Flysystem; contact `organization_id` validated against the caller's account; index pages tenant-scoped; Inertia shared props expose no secrets; `.env` not tracked.

### Advisories reviewed as not applicable
CVE-2026-114509 (token API guard — only session guard used), CVE-2026-142650 (PostgreSQL grammar — SQLite), CVE-2026-142643 (MySQL `exists` — SQLite), X-Forwarded-Prefix advisories (header not trusted), broadcasting JSONP (not configured), league/commonmark (no Markdown rendering), phpunit/psysh/symfony-yaml (dev only).
