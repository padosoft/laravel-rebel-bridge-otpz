# rebel-package-dev skill

Invoke this skill before any non-trivial implementation work on this package.

## Dev loop

```
composer test         # Pest (all tests)
composer phpstan      # PHPStan level max
composer pint -- --test   # Pint code style check (no auto-fix)
vendor/bin/pint       # auto-fix style
```

## PHPStan max recipes

| Problem | Fix |
|---------|-----|
| `mixed` can't be cast | Narrow first: `is_int($x) ? $x : 5` |
| `config()` returns `mixed` | `is_int($v = config('k', 5)) ? $v : 5` |
| `json_decode` type | `/** @var array<array-key, mixed> $d */ $d = json_decode($s, true)` |
| `list<A\|B>` destructuring | `$item = $arr[0]; if (! $item instanceof A) { throw ... }` |
| Redundant instanceof | Remove — PHPStan knows the type from the branch |

## Key design decisions in this package

- **OtpzBroker seam**: `OtpzBrokerImpl` (real) / `FakeOtpzBroker` (tests). Always inject
  `OtpzBroker` into the driver.
- **No AttemptOtp**: otpz's `AttemptOtp::handle()` requires an HTTP session + signed URL.
  For step-up verify, replicate the business rules directly (active status, expiry, attempts,
  `Hash::check`) and mark as USED on success.
- **Fail closed**: any `\Throwable` → `start()` returns `null`, `verify()` returns `false`.
- **Audit**: three events — `stepup.otpz.started`, `.verified`, `.failed` — each with
  `channel: 'email'`, `aal: Aal::Aal2`, `amr: ['otp']`. Never the code.
- **Feature detection**: `class_exists(CreateOtp::class)` before registering the driver.

## Adding tests

Tests live in `tests/Feature/`. Use `FakeOtpzBroker` for all offline tests:

```php
$fake = new FakeOtpzBroker;
app()->instance(OtpzBroker::class, $fake);
$driver = app(OtpzStepUpDriver::class);
$ref = $driver->start(otpzCtx($user));
expect($driver->verify(otpzCtx($user), $fake->defaultCode, $ref))->toBeTrue();
```
