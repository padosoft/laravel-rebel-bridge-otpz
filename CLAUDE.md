# CLAUDE.md — AI working guide for `padosoft/laravel-rebel-bridge-otpz`

> Working on this package with an AI agent (Claude Code, Cursor, Copilot, Codex)? Read this first.
> Plain Markdown — every tool can read it.

## What this package is

A step-up driver that bridges **benbjurstrom/otpz** (email one-time-passcode / magic-code login)
into the Laravel Rebel step-up framework. When an authenticated user must re-confirm a sensitive
action (checkout, wire transfer, settings change…) this driver:

1. Issues a fresh OTP via otpz (`CreateOtp`) and emails it to the subject.
2. Returns the stored OTP record's UUID as an opaque reference.
3. Verifies the submitted code against the hashed stored code (expiry + attempt limits enforced).
4. Emits `stepup.otpz.started / .verified / .failed` audit events to `rebel_auth_events`.

Part of the **Laravel Rebel** suite. The shared language (value objects, contracts, audit trail)
lives in `padosoft/laravel-rebel-core`; the step-up contracts + `DriverRegistry` live in
`padosoft/laravel-rebel-step-up`. This bridge only wires otpz into them.

## Non-negotiable conventions

- `declare(strict_types=1)` in every PHP file; `final` classes; constructor property promotion.
- **PHPStan level max** must stay green. Never add `@phpstan-ignore`, baseline entries, or
  `assert()`/inline `@var` to silence errors — fix the root cause. Common recipes:
  - narrow `mixed` before casting: `is_int($x) ? $x : 5`;
  - `json_decode($s, true)` is `array<array-key, mixed>`;
  - `config()` returns `mixed` — always narrow before use.
- **Tests:** Pest, Testbench. Cover happy path, fail-closed, empty state. All tests run offline
  via `FakeOtpzBroker` — no real email/DB otpz call needed.
- **Style:** Pint (`composer pint`). **Docs/comments in English.**
- Package wiring uses `spatie/laravel-package-tools`.

## Security rules

- Never log the OTP code in any audit event or log entry. The `AuditLogger` + `Redactor`
  sanitize metadata, but the driver must not put the code there in the first place.
- Fail closed on any `\Throwable`: `start()` returns `null`; `verify()` returns `false`.
- otpz's `AttemptOtp` action is HTTP-coupled (signed URL + session ID). For step-up, use
  `OtpzBrokerImpl::verify()` which re-implements the same business rules (status active, not
  expired, ≤ 3 attempts, `Hash::check`) without the HTTP constraint.

## Seam pattern

`OtpzBroker` (interface) ← `OtpzBrokerImpl` (real, feature-detected) / `FakeOtpzBroker` (tests).
Inject `OtpzBroker` into `OtpzStepUpDriver`, never the otpz classes directly. This keeps the
driver testable without the otpz package being installed.

## Definition of Done (per change)

1. Red → green with Pest; `composer phpstan` (max) + `composer pint -- --test` clean.
2. One feature branch, one PR to `main`. CI matrix **PHP 8.3/8.4/8.5 × Laravel 12/13** green.
3. Update `README.md` + `CHANGELOG.md`. Squash-merge.
4. `git tag vX.Y.Z && git push origin vX.Y.Z` + `gh release create`. Stay in `0.1.x`.

## Skills

This repo ships `.claude/skills/rebel-package-dev/`. Invoke before non-trivial work.

## Session startup

1. Read `CLAUDE.md` (this file).
2. Read `AGENTS.md` (branching + Definition of Done + guardrails).
3. Implement, then run `composer test && composer phpstan && composer pint -- --test`.
