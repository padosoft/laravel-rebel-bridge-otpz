<?php

declare(strict_types=1);

namespace Padosoft\Rebel\Bridge\Otpz\Tests\Fixtures;

use BenBjurstrom\Otpz\Models\Concerns\HasOtps;
use BenBjurstrom\Otpz\Models\Concerns\Otpable;
use BenBjurstrom\Otpz\Models\Otp;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Minimal user fixture that implements the Otpable interface so the real
 * OtpzBroker and the driver's isAvailableFor() check work in tests.
 */
class User extends Authenticatable implements Otpable
{
    use HasOtps, Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    public $timestamps = true;

    /**
     * @return HasMany<Otp, $this>
     */
    public function otps(): HasMany
    {
        return $this->hasMany(Otp::class);
    }

    public function hasVerifiedEmail(): bool
    {
        return true;
    }

    public function markEmailAsVerified(): bool
    {
        return true;
    }

    public function sendEmailVerificationNotification(): void {}

    public function getEmailForVerification(): string
    {
        return (string) $this->getAttribute('email');
    }
}
