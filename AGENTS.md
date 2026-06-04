# AGENTS.md — operational rules for `padosoft/laravel-rebel-bridge-otpz`

> Contract for every agent and human working here. Read at the start of every session.

## Stack & target

- **Laravel 12 + 13**, **PHP 8.3 + 8.4 + 8.5**. Constraint: `illuminate/support: ^12.0|^13.0`, `php: ^8.3`.
- Testbench `^10.0|^11.0`, **Pest 4**, **Larastan 3** (PHPStan **level max**), **Pint** (preset `laravel`),
  `spatie/laravel-package-tools`.
- Namespace PSR-4: `Padosoft\Rebel\Bridge\Otpz\`. Composer name: `padosoft/laravel-rebel-bridge-otpz`.
- `benbjurstrom/otpz` is **require-dev + suggest** only — the bridge feature-detects it at runtime.

## Branching & PR

- One branch per macro-task: `feat/<macro>` from `main`.
- Sub-tasks = local commits on the macro branch (no separate PRs for sub-tasks).
- When macro is complete: push → `gh pr create feat/<macro> → main` → CI green → merge → tag/release.

## Definition of Done

### Local loop (per sub-task)

1. Implement + guardrails (Pest for all logic).
2. Green locally: `composer test` · `composer phpstan` (level max) · `composer pint -- --test`.
3. Commit. Update `CHANGELOG.md` + `README.md` if user-facing.

### GitHub gate (once per PR)

1. `git push` branch; `gh pr create`.
2. Await CI all green (PHP 8.3/8.4/8.5 × Laravel 12/13 + quality job).
3. Green → squash-merge. Then `git tag vX.Y.Z && git push origin vX.Y.Z` + `gh release create`.

## Guardrails (mandatory)

- Every sub-task includes unit tests (Pest). No "done" without green tests + clean static analysis.
- `OtpzBroker` seam: all otpz calls go through the broker interface. Never instantiate otpz
  classes directly in `OtpzStepUpDriver`. This is non-negotiable for testability.
- Fail closed: `start()` → `null` on any error; `verify()` → `false` on any error.
- Never log the OTP code: not in metadata, not in any log channel.
- PHPStan level max: no baselines, no `@phpstan-ignore`, no `assert()`, no inline `@var`.

## Security design-lock

- All audit events go through `AuditLogger` → `rebel_auth_events` (never session, never log file).
- OTP code is stored hashed in DB (otpz uses `code: 'hashed'` cast). The bridge only stores the
  UUID reference (opaque), not the code.
- Verify logic replicates otpz's business rules (status, expiry, attempts, `Hash::check`) without
  the HTTP-session / signed-URL coupling that `AttemptOtp` requires.

## Banner & assets

Banner shared in `resources/screenshoots/Laravel-Rebel-banner.png`.
