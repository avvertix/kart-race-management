<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What the organizer can do now on an Enrollment. An Enrollment is in every step it needs, or in none while it waits for
 * the driver, see Enrollment::steps().
 */
enum EnrollmentStep: string
{
    case PaymentProof = 'payment-proof';

    /**
     * A first licence the driver can pay only after the organizer's go-ahead.
     */
    case PaymentGoAhead = 'payment-go-ahead';

    /**
     * A declared Licence to verify, or a Licence Request to review or emit.
     */
    case Licence = 'licence';

    case RaceNumber = 'race-number';
    case Ready = 'ready';

    /**
     * The human readable name of the step.
     */
    public function label(): string
    {
        return trans("licences.enrollment_step.{$this->value}.label");
    }

    /**
     * What the Enrollments in the step need, in a sentence.
     */
    public function description(): string
    {
        return trans("licences.enrollment_step.{$this->value}.description");
    }
}
