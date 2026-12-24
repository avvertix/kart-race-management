<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The active Enrollments the organizer looks for by what the driver still has to pay, see EnrollmentList.
 */
enum EnrollmentPaymentFilter: string
{
    /**
     * Something is left to pay and no proof waits for the organizer.
     */
    case Due = 'due';

    /**
     * The balance is still due after its due date, see Enrollment::isOverdue().
     */
    case Overdue = 'overdue';

    /**
     * The human readable name of the filter.
     */
    public function label(): string
    {
        return trans("licences.enrollment_payment_filter.{$this->value}");
    }
}
