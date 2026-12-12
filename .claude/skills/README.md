# Audit skills used on TrialLarvelWithAI

Project-scoped Claude Code skills (installed only in this repo, under `.claude/skills/`).

| Audit category (Task 2) | Skill | Source | License |
|---|---|---|---|
| Security Audit — SQL injection, XSS, CSRF, authorization, mass assignment | [`laravel-security`](laravel-security/SKILL.md) | Found: [HamzaAlayed/laravel-claude-agents](https://github.com/HamzaAlayed/laravel-claude-agents/tree/fbd7f5b8d664dbe244f4a69d5dcad37d63db1e38/skills/laravel-security) @ `fbd7f5b` | MIT |
| Performance Audit — response time, caching, resource consumption | [`laravel-performance-audit`](laravel-performance-audit/SKILL.md) | Written for this project (no concise, licensed equivalent found — candidates were either unlicensed or 1,000+ line GPL-2.0) | Project |
| Database Optimization — N+1, indexing, Eloquent queries | [`eloquent-performance`](eloquent-performance/SKILL.md) | Found: HamzaAlayed/laravel-claude-agents @ `fbd7f5b` | MIT |
| Code Review & Architecture — clean code, SOLID, Laravel best practices | [`laravel-conventions`](laravel-conventions/SKILL.md) (+ `reference/antipatterns.md`) | Found: HamzaAlayed/laravel-claude-agents @ `fbd7f5b` | MIT |
| Testing & QA — functional tests, edge cases, error handling | [`laravel-testing`](laravel-testing/SKILL.md) | Found: HamzaAlayed/laravel-claude-agents @ `fbd7f5b` | MIT |

Notes

- Every vendored file was read in full before installation. Upstream text is unchanged except one line in `laravel-security/SKILL.md`: the upstream 68 KB AWS/production release checklist (`references/production-security-checklist.md`) was deliberately **not** vendored, and the line pointing at it says so.
- The upstream skills target Laravel 13; this app is Laravel 11. L13-only primitives they mention (`#[Authorize]`, `Cache::memo()`, `automaticallyEagerLoadRelationships`) are treated as "not applicable" during the audit, not as findings.
- MIT license text for the vendored skills: [`LICENSE-HamzaAlayed-MIT`](LICENSE-HamzaAlayed-MIT).

Search performed: `SearchSkills` (claude.ai catalog — no Laravel results) and GitHub code search for `filename:SKILL.md` + `laravel security` / `laravel` / `eloquent` / `laravel performance`.
