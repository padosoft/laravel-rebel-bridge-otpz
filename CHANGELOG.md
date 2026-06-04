# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - 2026-06-04

### Added

- `OtpzStepUpDriver` — step-up driver backed by `benbjurstrom/otpz`, key `otpz`, AAL2 non-phishing-resistant, AMR `['otp']`.
- `OtpzBroker` contract + `OtpzBrokerImpl` — seam wrapping `CreateOtp` for issue and direct DB verification for verify; the seam decouples the driver from otpz's HTTP-bound `AttemptOtp` action.
- `FakeOtpzBroker` — deterministic in-memory broker for offline tests (configurable: capable/not-capable, send-failure, custom code).
- `RebelOtpzBridgeServiceProvider` — feature-detected registration: registers the driver only when `rebel-bridge-otpz.drivers.otpz = true` **and** `benbjurstrom/otpz` is installed.
- `config/rebel-bridge-otpz.php` — `drivers.otpz` (bool default `true`) + `options.max_attempts` (default `3`).
- Audit events via core `AuditLogger` → `rebel_auth_events`: `stepup.otpz.started`, `stepup.otpz.verified`, `stepup.otpz.failed` — each carries `channel: 'email'`, `aal: 'aal2'`, `amr: ['otp']`, `subjectType`, `subjectId`, `purpose`. The OTP code is never logged.
- 15 Pest tests covering: registration, assurance, isAvailableFor, start (issues + emits audit), verify (correct → true + verified event, wrong → false + failed event, null ref, single-use, Throwable → false), and no-code-in-audit assertion.
- `CLAUDE.md` and `AGENTS.md` operational guides.
- `.claude/skills/rebel-package-dev/` invocable skill for AI agents.
- CI matrix `PHP 8.3/8.4/8.5 × Laravel 12/13` via GitHub Actions.
