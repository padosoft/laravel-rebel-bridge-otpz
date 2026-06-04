<?php

declare(strict_types=1);

namespace Padosoft\Rebel\Bridge\Otpz\Testing;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use Padosoft\Rebel\Bridge\Otpz\Contracts\OtpzBroker;

/**
 * Deterministic, fully in-memory {@see OtpzBroker} for offline tests.
 *
 * Usage in tests:
 *   $fake = new FakeOtpzBroker();
 *   $ref  = $fake->issue($user);           // stores 'test-otp-code' keyed by $ref
 *   $fake->verify($ref, 'test-otp-code');  // true
 *   $fake->verify($ref, 'wrong');          // false
 *   $fake->verify($ref, 'test-otp-code'); // false — already consumed (single-use)
 *
 * To simulate a subject that cannot receive OTPs, pass `capable: false`.
 * To simulate a send error, call `$fake->failOnIssue = true`.
 */
final class FakeOtpzBroker implements OtpzBroker
{
    /** Default code served for every new issue. */
    public string $defaultCode = 'test-otp-code';

    /** When true, issue() throws a RuntimeException to simulate a send failure. */
    public bool $failOnIssue = false;

    /** @var array<string, string> reference → plaintext code (consumed entries are removed) */
    private array $issued = [];

    public function __construct(
        private readonly bool $capable = true,
    ) {}

    public function issue(Authenticatable $subject): string
    {
        if ($this->failOnIssue) {
            throw new \RuntimeException('FakeOtpzBroker: simulated send failure');
        }

        $reference = (string) Str::uuid();
        $this->issued[$reference] = $this->defaultCode;

        return $reference;
    }

    public function verify(string $reference, string $code): bool
    {
        if (! array_key_exists($reference, $this->issued)) {
            return false;
        }

        $stored = $this->issued[$reference];

        if (! hash_equals($stored, $code)) {
            return false;
        }

        // Single-use: remove after successful verification.
        unset($this->issued[$reference]);

        return true;
    }

    public function isCapable(Authenticatable $subject): bool
    {
        return $this->capable;
    }

    /**
     * Inspect how many pending (unverified) OTPs are held in memory. Useful in
     * assertions to confirm start() was called exactly once.
     */
    public function pendingCount(): int
    {
        return count($this->issued);
    }

    /**
     * True if the given reference has been issued and not yet consumed/expired.
     */
    public function hasPending(string $reference): bool
    {
        return array_key_exists($reference, $this->issued);
    }
}
