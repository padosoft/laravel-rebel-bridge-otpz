<?php

declare(strict_types=1);

namespace Padosoft\Rebel\Bridge\Otpz\Drivers;

use Padosoft\Rebel\Bridge\Otpz\Contracts\OtpzBroker;
use Padosoft\Rebel\Core\Assurance\Aal;
use Padosoft\Rebel\Core\Assurance\AssuranceLevel;
use Padosoft\Rebel\Core\Audit\AuditEvent;
use Padosoft\Rebel\Core\Contracts\AuditLogger;
use Padosoft\Rebel\StepUp\Contracts\StepUpDriver;
use Padosoft\Rebel\StepUp\StepUpContext;

/**
 * Step-up driver that delivers a one-time passcode to the subject's email
 * address via the benbjurstrom/otpz package.
 *
 * Assurance: AAL2 (the user holds an authenticated session = first factor;
 * the emailed OTP = second factor). NOT phishing-resistant — an OTP can be
 * intercepted or forwarded in real time.
 *
 * Replay prevention: the OTP record is stored in the database; after one
 * successful verify() it is marked USED and cannot be redeemed again.
 * After three failed attempts it is invalidated (ATTEMPTED). After the
 * configured expiry window it is marked EXPIRED. All of this happens inside
 * the OtpzBroker implementation.
 *
 * Audit trail (via AuditLogger → rebel_auth_events, never session):
 *   - stepup.otpz.started  — start() called, OTP issued and emailed
 *   - stepup.otpz.verified — verify() called, correct code accepted
 *   - stepup.otpz.failed   — verify() called, wrong/expired/consumed code
 * The OTP code itself is NEVER present in any audit metadata.
 */
final class OtpzStepUpDriver implements StepUpDriver
{
    public function __construct(
        private readonly OtpzBroker $broker,
        private readonly AuditLogger $audit,
    ) {}

    public function key(): string
    {
        return 'otpz';
    }

    public function assurance(): AssuranceLevel
    {
        return new AssuranceLevel(
            aal: Aal::Aal2,
            phishingResistant: false,
            amr: ['otp'],
        );
    }

    public function isAvailableFor(StepUpContext $context): bool
    {
        return $this->broker->isCapable($context->subject);
    }

    /**
     * Issue an otpz one-time passcode to the subject's email and return the
     * opaque reference (the UUID of the stored Otp record). Returns null on
     * any error (fail-closed).
     */
    public function start(StepUpContext $context): ?string
    {
        try {
            $reference = $this->broker->issue($context->subject);
        } catch (\Throwable) {
            return null;
        }

        $this->audit->record(new AuditEvent(
            type: 'stepup.otpz.started',
            subjectType: $context->subjectType(),
            subjectId: $context->subjectId(),
            channel: 'email',
            purpose: $context->purpose,
            aal: Aal::Aal2,
            amr: ['otp'],
        ));

        return $reference;
    }

    /**
     * Verify the code submitted by the user against the OTP identified by
     * $reference. Returns true on success, false on any failure (fail-closed).
     */
    public function verify(StepUpContext $context, string $input, ?string $reference): bool
    {
        if ($reference === null || $reference === '') {
            $this->recordFailed($context);

            return false;
        }

        try {
            $ok = $this->broker->verify($reference, $input);
        } catch (\Throwable) {
            $this->recordFailed($context);

            return false;
        }

        if ($ok) {
            $this->audit->record(new AuditEvent(
                type: 'stepup.otpz.verified',
                subjectType: $context->subjectType(),
                subjectId: $context->subjectId(),
                channel: 'email',
                purpose: $context->purpose,
                aal: Aal::Aal2,
                amr: ['otp'],
            ));
        } else {
            $this->recordFailed($context);
        }

        return $ok;
    }

    private function recordFailed(StepUpContext $context): void
    {
        $this->audit->record(new AuditEvent(
            type: 'stepup.otpz.failed',
            subjectType: $context->subjectType(),
            subjectId: $context->subjectId(),
            channel: 'email',
            purpose: $context->purpose,
            aal: Aal::Aal2,
            amr: ['otp'],
        ));
    }
}
