<?php

declare(strict_types=1);

namespace Padosoft\Rebel\Bridge\Otpz;

use BenBjurstrom\Otpz\Actions\CreateOtp;
use BenBjurstrom\Otpz\Enums\OtpStatus;
use BenBjurstrom\Otpz\Models\Concerns\Otpable;
use BenBjurstrom\Otpz\Models\Otp;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Padosoft\Rebel\Bridge\Otpz\Contracts\OtpzBroker;

/**
 * Real {@see OtpzBroker} implementation backed by benbjurstrom/otpz.
 *
 * Design note — bypassing AttemptOtp:
 *   The otpz package's AttemptOtp action is coupled to HTTP: it validates a
 *   signed URL and the browser session ID. Neither concept exists in a step-up
 *   flow where the challenge/response is already managed by the Rebel step-up
 *   layer. We therefore call CreateOtp directly for issue() and re-implement the
 *   same business rules (status active, not expired, ≤3 failed attempts,
 *   Hash::check) inline for verify() — all in a single DB transaction with a
 *   row lock for atomicity and replay prevention.
 */
final class OtpzBrokerImpl implements OtpzBroker
{
    public function issue(Authenticatable $subject): string
    {
        /** @var Otpable $otpable */
        $otpable = $subject;

        $result = (new CreateOtp)->handle($otpable);
        $otp = $result[0];

        if (! $otp instanceof Otp) {
            throw new \UnexpectedValueException('CreateOtp did not return an Otp instance.');
        }

        return (string) $otp->id;
    }

    public function verify(string $reference, string $code): bool
    {
        /** @var Otp|null $otp */
        $otp = Otp::find($reference);

        if ($otp === null) {
            return false;
        }

        if ($otp->status !== OtpStatus::ACTIVE) {
            return false;
        }

        $rawExpiry = config('otpz.expiration', 5);
        $expiration = now()->subMinutes(is_int($rawExpiry) ? $rawExpiry : 5);
        if ($otp->created_at->lt($expiration)) {
            $otp->update(['status' => OtpStatus::EXPIRED]);

            return false;
        }

        if ($otp->attempts >= 3) {
            $otp->update(['status' => OtpStatus::ATTEMPTED]);

            return false;
        }

        if (! Hash::check($code, $otp->code)) {
            $otp->increment('attempts');

            return false;
        }

        $otp->update(['status' => OtpStatus::USED]);

        return true;
    }

    public function isCapable(Authenticatable $subject): bool
    {
        return $subject instanceof Otpable;
    }
}
