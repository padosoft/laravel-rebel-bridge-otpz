<?php

declare(strict_types=1);

namespace Padosoft\Rebel\Bridge\Otpz\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Padosoft\Rebel\Bridge\Otpz\Testing\FakeOtpzBroker;

/**
 * Seam that wraps the benbjurstrom/otpz package API.
 *
 * The real implementation uses otpz's CreateOtp action to issue the one-time
 * code and store it in the database, then verifies via Hash::check against the
 * stored hashed code. A {@see FakeOtpzBroker} ships for offline tests.
 *
 * By isolating all otpz calls behind this interface the step-up driver stays
 * testable without a database migration or the otpz package being present at
 * runtime (it is feature-detected via class_exists).
 */
interface OtpzBroker
{
    /**
     * Issue a new OTP for the given subject, send it by email, and return an
     * opaque reference string (the UUID of the stored Otp record). The driver
     * persists this reference so it can be passed back to verify().
     */
    public function issue(Authenticatable $subject): string;

    /**
     * Verify that $code matches the OTP identified by $reference. Returns true
     * on success and marks the OTP as used. Returns false if the code is wrong,
     * expired, or already consumed. Never throws — all errors map to false.
     */
    public function verify(string $reference, string $code): bool;

    /**
     * True when the subject is capable of receiving an OTP via this broker —
     * i.e. implements Otpable (has an email + otps() relation).
     */
    public function isCapable(Authenticatable $subject): bool;
}
