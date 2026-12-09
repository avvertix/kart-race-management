<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What an active Enrollment still needs, as the organizer works through them. An Enrollment is in every step it needs,
 * see Enrollment::steps().
 */
enum EnrollmentStep: string
{
    case Ready = 'ready';
    case PaymentProof = 'payment-proof';
    case LicenceToVerify = 'licence-to-verify';
    case LicenceRequest = 'licence-request';
    case Payment = 'payment';
    case Competitor = 'competitor';
    case Overdue = 'overdue';

    /**
     * The Licence can't be enrolled: not a driver licence, or not valid in the championship year.
     */
    case LicenceNotValid = 'licence-not-valid';

    /**
     * The steps the organizer acts on.
     *
     * @return array<int, self>
     */
    public static function yourTurn(): array
    {
        return [self::Ready, self::PaymentProof, self::LicenceToVerify];
    }

    /**
     * The steps that wait for the driver, or for the licence to be emitted.
     *
     * @return array<int, self>
     */
    public static function waiting(): array
    {
        return [self::LicenceRequest, self::Payment, self::Competitor];
    }

    /**
     * The steps where the organizer decides whether to keep the Enrollment.
     *
     * @return array<int, self>
     */
    public static function followUp(): array
    {
        return [self::Overdue, self::LicenceNotValid];
    }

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
