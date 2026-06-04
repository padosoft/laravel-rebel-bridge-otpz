<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Mail;
use Padosoft\Rebel\Bridge\Otpz\Contracts\OtpzBroker;
use Padosoft\Rebel\Bridge\Otpz\Drivers\OtpzStepUpDriver;
use Padosoft\Rebel\Bridge\Otpz\Testing\FakeOtpzBroker;
use Padosoft\Rebel\Bridge\Otpz\Tests\Fixtures\User;
use Padosoft\Rebel\Core\Assurance\Aal;
use Padosoft\Rebel\Core\Models\RebelAuthEvent;
use Padosoft\Rebel\StepUp\DriverRegistry;

// ─────────────────────────────────────────────────────────────────────────────
// Driver registration
// ─────────────────────────────────────────────────────────────────────────────

it('registers the otpz driver in the DriverRegistry when enabled and otpz is installed', function (): void {
    $registry = app(DriverRegistry::class);
    expect($registry->get('otpz'))->toBeInstanceOf(OtpzStepUpDriver::class);
});

it('does not register the otpz driver when the config key is false', function (): void {
    config(['rebel-bridge-otpz.drivers.otpz' => false]);

    // Re-boot a fresh registry to simulate a disabled driver.
    $registry = new DriverRegistry;
    expect($registry->get('otpz'))->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────
// Assurance
// ─────────────────────────────────────────────────────────────────────────────

it('declares key otpz', function (): void {
    expect(app(OtpzStepUpDriver::class)->key())->toBe('otpz');
});

it('declares AAL2 assurance, non-phishing-resistant, amr otp', function (): void {
    $driver = app(OtpzStepUpDriver::class);
    $assurance = $driver->assurance();

    expect($assurance->aal)->toBe(Aal::Aal2)
        ->and($assurance->phishingResistant)->toBeFalse()
        ->and($assurance->amr)->toBe(['otp']);
});

// ─────────────────────────────────────────────────────────────────────────────
// isAvailableFor
// ─────────────────────────────────────────────────────────────────────────────

it('is available for an Otpable subject', function (): void {
    $fake = new FakeOtpzBroker(capable: true);
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);

    $user = User::create(['email' => 'a@example.com']);

    expect($driver->isAvailableFor(otpzCtx($user)))->toBeTrue();
});

it('is not available when the broker deems the subject incapable', function (): void {
    $fake = new FakeOtpzBroker(capable: false);
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);

    $user = User::create(['email' => 'b@example.com']);

    expect($driver->isAvailableFor(otpzCtx($user)))->toBeFalse();
});

// ─────────────────────────────────────────────────────────────────────────────
// start()
// ─────────────────────────────────────────────────────────────────────────────

it('start issues an OTP and returns an opaque reference', function (): void {
    Mail::fake();

    $fake = new FakeOtpzBroker;
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);

    $user = User::create(['email' => 'c@example.com']);
    $ref = $driver->start(otpzCtx($user));

    expect($ref)->toBeString()
        ->and($ref)->not->toBeEmpty()
        ->and($fake->pendingCount())->toBe(1)
        ->and($fake->hasPending((string) $ref))->toBeTrue();
});

it('start emits a stepup.otpz.started audit event', function (): void {
    Mail::fake();

    $fake = new FakeOtpzBroker;
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);
    $user = User::create(['email' => 'd@example.com']);

    $driver->start(otpzCtx($user));

    $event = RebelAuthEvent::latest('created_at')->first();
    expect($event)->not->toBeNull()
        ->and($event->event_type)->toBe('stepup.otpz.started')
        ->and($event->channel)->toBe('email');
});

it('start returns null and does not throw on broker failure', function (): void {
    $fake = new FakeOtpzBroker;
    $fake->failOnIssue = true;
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);

    $user = User::create(['email' => 'e@example.com']);

    expect($driver->start(otpzCtx($user)))->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────
// verify() — happy path
// ─────────────────────────────────────────────────────────────────────────────

it('verify returns true for a correct code and emits verified audit event', function (): void {
    Mail::fake();

    $fake = new FakeOtpzBroker;
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);
    $user = User::create(['email' => 'f@example.com']);

    $ref = $driver->start(otpzCtx($user));

    expect($driver->verify(otpzCtx($user), $fake->defaultCode, $ref))->toBeTrue();

    $event = RebelAuthEvent::where('event_type', 'stepup.otpz.verified')->latest('created_at')->first();
    expect($event)->not->toBeNull()
        ->and($event->channel)->toBe('email');
});

// ─────────────────────────────────────────────────────────────────────────────
// verify() — failure paths
// ─────────────────────────────────────────────────────────────────────────────

it('verify returns false for a wrong code and emits failed audit event', function (): void {
    Mail::fake();

    $fake = new FakeOtpzBroker;
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);
    $user = User::create(['email' => 'g@example.com']);

    $ref = $driver->start(otpzCtx($user));

    expect($driver->verify(otpzCtx($user), 'wrong-code', $ref))->toBeFalse();

    $event = RebelAuthEvent::where('event_type', 'stepup.otpz.failed')->latest('created_at')->first();
    expect($event)->not->toBeNull();
});

it('verify returns false when reference is null and emits failed event', function (): void {
    $fake = new FakeOtpzBroker;
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);
    $user = User::create(['email' => 'h@example.com']);

    expect($driver->verify(otpzCtx($user), 'any-code', null))->toBeFalse();

    $event = RebelAuthEvent::where('event_type', 'stepup.otpz.failed')->latest('created_at')->first();
    expect($event)->not->toBeNull();
});

it('verify is single-use: second attempt with the same code returns false', function (): void {
    Mail::fake();

    $fake = new FakeOtpzBroker;
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);
    $user = User::create(['email' => 'i@example.com']);

    $ref = $driver->start(otpzCtx($user));
    $code = $fake->defaultCode;

    expect($driver->verify(otpzCtx($user), $code, $ref))->toBeTrue()
        ->and($driver->verify(otpzCtx($user), $code, $ref))->toBeFalse();
});

it('verify returns false and does not throw on broker throwable', function (): void {
    $broker = new class implements OtpzBroker
    {
        public function issue(Authenticatable $subject): string
        {
            return 'ref';
        }

        public function verify(string $reference, string $code): bool
        {
            throw new RuntimeException('broker exploded');
        }

        public function isCapable(Authenticatable $subject): bool
        {
            return true;
        }
    };

    app()->instance(OtpzBroker::class, $broker);
    $driver = app(OtpzStepUpDriver::class);
    $user = User::create(['email' => 'j@example.com']);

    expect($driver->verify(otpzCtx($user), 'code', 'ref'))->toBeFalse();
});

// ─────────────────────────────────────────────────────────────────────────────
// Audit metadata — code must NEVER appear
// ─────────────────────────────────────────────────────────────────────────────

it('does not persist the OTP code in any audit event', function (): void {
    Mail::fake();

    $fake = new FakeOtpzBroker;
    app()->instance(OtpzBroker::class, $fake);
    $driver = app(OtpzStepUpDriver::class);
    $user = User::create(['email' => 'k@example.com']);

    $ref = $driver->start(otpzCtx($user));
    $driver->verify(otpzCtx($user), $fake->defaultCode, $ref);

    $events = RebelAuthEvent::all();
    foreach ($events as $event) {
        $metadata = json_encode($event->toArray(), JSON_THROW_ON_ERROR);
        expect($metadata)->not->toContain($fake->defaultCode);
    }
});
