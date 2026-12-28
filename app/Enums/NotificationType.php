<?php

declare(strict_types=1);

namespace App\Enums;

use App\Notifications\AccountNotification;
use App\Notifications\EnrollmentBalanceDue;
use App\Notifications\EnrollmentConfirmed;
use App\Notifications\EnrollmentNeedsAction;
use App\Notifications\EnrollmentPaymentAllowed;
use App\Notifications\EnrollmentPaymentConfirmed;
use App\Notifications\EnrollmentPaymentRejected;
use App\Notifications\EnrollmentRejected;
use App\Notifications\LicenceEmitted;
use App\Notifications\LicenceRequestChangesRequested;
use App\Notifications\LicenceRequestReceived;
use App\Notifications\LicenceRequestRejected;
use App\Notifications\LicenceRequestSubmitted;
use App\Notifications\LicenceRequestUnfinished;
use App\Notifications\LicenceRequestVerified;

/**
 * The notifications a User can receive, each by email and in the app. The value keys the User's email preferences.
 */
enum NotificationType: string
{
    case LicenceRequestReceived = 'licence_request_received';

    case LicenceRequestChangesRequested = 'licence_request_changes_requested';

    case LicenceRequestUnfinished = 'licence_request_unfinished';

    case LicenceRequestVerified = 'licence_request_verified';

    case LicenceRequestRejected = 'licence_request_rejected';

    case LicenceEmitted = 'licence_emitted';

    case EnrollmentConfirmed = 'enrollment_confirmed';

    case EnrollmentRejected = 'enrollment_rejected';

    case EnrollmentNeedsAction = 'enrollment_needs_action';

    case EnrollmentPaymentAllowed = 'enrollment_payment_allowed';

    case EnrollmentPaymentConfirmed = 'enrollment_payment_confirmed';

    case EnrollmentPaymentRejected = 'enrollment_payment_rejected';

    case EnrollmentBalanceDue = 'enrollment_balance_due';

    /**
     * Sent to the organizers at most once a day, with the requests that have something new to check.
     */
    case LicenceRequestSubmitted = 'licence_request_submitted';

    /**
     * The type of a notification kept in the app, from the class stored with it.
     */
    public static function fromNotificationClass(string $class): ?self
    {
        return collect(self::cases())->first(fn (self $type): bool => $type->notificationClass() === $class);
    }

    /**
     * @return class-string<AccountNotification>
     */
    public function notificationClass(): string
    {
        return match ($this) {
            self::LicenceRequestReceived => LicenceRequestReceived::class,
            self::LicenceRequestChangesRequested => LicenceRequestChangesRequested::class,
            self::LicenceRequestUnfinished => LicenceRequestUnfinished::class,
            self::LicenceRequestVerified => LicenceRequestVerified::class,
            self::LicenceRequestRejected => LicenceRequestRejected::class,
            self::LicenceEmitted => LicenceEmitted::class,
            self::EnrollmentConfirmed => EnrollmentConfirmed::class,
            self::EnrollmentRejected => EnrollmentRejected::class,
            self::EnrollmentNeedsAction => EnrollmentNeedsAction::class,
            self::EnrollmentPaymentAllowed => EnrollmentPaymentAllowed::class,
            self::EnrollmentPaymentConfirmed => EnrollmentPaymentConfirmed::class,
            self::EnrollmentPaymentRejected => EnrollmentPaymentRejected::class,
            self::EnrollmentBalanceDue => EnrollmentBalanceDue::class,
            self::LicenceRequestSubmitted => LicenceRequestSubmitted::class,
        };
    }

    /**
     * Whether it is sent to the organizers instead of the applicant.
     */
    public function isForOrganizers(): bool
    {
        return $this === self::LicenceRequestSubmitted;
    }

    /**
     * The human readable name of the notification.
     */
    public function label(): string
    {
        return trans("notification-types.label.{$this->value}");
    }

    /**
     * When the notification is sent.
     */
    public function description(): string
    {
        return trans("notification-types.description.{$this->value}");
    }
}
