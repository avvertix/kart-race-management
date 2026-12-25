<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\EnrollmentStatus;
use App\Enums\LicenceRequestStatus;
use App\Models\BibReservation;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use App\Models\User;

/**
 * What the driver still has to do for an Enrollment, as their enrollment page lists it: the licence, the payment, the
 * race number and the competitor. A task is done, todo when it is the driver's turn, or waiting when it is the
 * organizer's.
 */
class EnrollmentProgress
{
    /**
     * @param  array<int, array{key: 'licence'|'payment'|'race-number'|'competitor', title: string, detail: string, state: 'done'|'todo'|'waiting'}>  $tasks
     * @param  ?array{documents: array<int, array{label: string, state: string, tone: string}>, sections: array<int, array{label: string, state: string}>, isDriversTurn: bool}  $licenceRequest
     */
    private function __construct(
        public readonly array $tasks,
        public readonly ?array $licenceRequest,
        public readonly ?BibReservation $reservation,
        public readonly int $dueNow,
    ) {}

    /**
     * The progress of the Enrollment, with its licence, licence request, payments and reservations loaded.
     */
    public static function of(Enrollment $enrollment, User $user): self
    {
        $licenceRequest = $enrollment->licence === null ? $enrollment->licenceRequest : null;
        $reservation = $enrollment->reservations->first(fn (BibReservation $reservation) => $reservation->status->holdsTheNumber());
        $dueNow = $enrollment->dueNow();

        if (! $enrollment->status->isActive()) {
            return new self([], null, $reservation, $dueNow);
        }

        $tasks = array_values(array_filter([
            self::licenceTask($enrollment, $licenceRequest),
            $enrollment->amount > 0 ? self::paymentTask($enrollment, $dueNow) : null,
            $reservation === null && $user->can('pickRaceNumber', $enrollment)
                ? self::task('race-number', __('Pick your race number'), __('Your option includes a race number for the whole championship. Pick it now: numbers are held first confirmed, first served.'), 'todo')
                : null,
            $enrollment->status === EnrollmentStatus::Submitted && $enrollment->isMissingCompetitor() && $enrollment->licence !== null
                ? self::task('competitor', __('Name the competitor'), __('The driver is underage: name the competitor before the organizer confirms.'), 'todo')
                : null,
        ]));

        return new self(
            $tasks,
            $licenceRequest !== null ? self::summarise($licenceRequest) : null,
            $reservation,
            $dueNow,
        );
    }

    /**
     * How many tasks wait for the driver.
     */
    public function todoCount(): int
    {
        return collect($this->tasks)->where('state', 'todo')->count();
    }

    /**
     * What a list of Enrollments shows for this one: the first task waiting for the driver, or who it waits for.
     */
    public function nextStep(Enrollment $enrollment): string
    {
        return match (true) {
            ! $enrollment->status->isActive() => $enrollment->status->label(),
            $this->firstTodo() !== null => collect($this->tasks)->firstWhere('state', 'todo')['title'],
            $enrollment->status === EnrollmentStatus::Confirmed => $enrollment->status->label(),
            default => __('Waiting for the organizer to confirm'),
        };
    }

    /**
     * The key of the first task waiting for the driver.
     */
    public function firstTodo(): ?string
    {
        return collect($this->tasks)->firstWhere('state', 'todo')['key'] ?? null;
    }

    /**
     * @param  'licence'|'payment'|'race-number'|'competitor'  $key
     * @param  'done'|'todo'|'waiting'  $state
     * @return array{key: 'licence'|'payment'|'race-number'|'competitor', title: string, detail: string, state: 'done'|'todo'|'waiting'}
     */
    private static function task(string $key, string $title, string $detail, string $state): array
    {
        return ['key' => $key, 'title' => $title, 'detail' => $detail, 'state' => $state];
    }

    /**
     * @return ?array{key: 'licence'|'payment'|'race-number'|'competitor', title: string, detail: string, state: 'done'|'todo'|'waiting'}
     */
    private static function licenceTask(Enrollment $enrollment, ?LicenceRequest $licenceRequest): ?array
    {
        $licence = $enrollment->licence;

        if ($licence !== null) {
            return self::task('licence', __('Licence'), $licence->licenceTypeLabel().' · '.$licence->number, $licence->isVerifiedOrEmitted() ? 'done' : 'waiting');
        }

        if ($enrollment->needsLicence()) {
            return self::task('licence', __('The licence request was rejected: choose another licence.'), (string) $licenceRequest?->rejection_reason, 'todo');
        }

        return match ($licenceRequest?->status) {
            null => null,
            LicenceRequestStatus::Draft => self::task('licence', __('Complete the licence request'), __('The driver\'s details and documents for the :year licence. What you enter is saved as you go.', ['year' => $licenceRequest->validity_year]), 'todo'),
            LicenceRequestStatus::ChangesRequested => self::task('licence', __('Fix the licence request'), __('The organizer asked for changes. Fix the flagged sections and documents, then send the request back.'), 'todo'),
            default => self::task('licence', __('Licence request sent'), __('The organizer is checking it: you get an email if something needs fixing.'), 'waiting'),
        };
    }

    /**
     * @return array{key: 'licence'|'payment'|'race-number'|'competitor', title: string, detail: string, state: 'done'|'todo'|'waiting'}
     */
    private static function paymentTask(Enrollment $enrollment, int $dueNow): array
    {
        $format = fn (int $amount) => $enrollment->currency->format($amount);
        $renewal = $enrollment->option?->covers_licence_renewal ? ' '.__('It also pays the licence.') : '';

        return match (true) {
            $enrollment->isPaymentSettled() => self::task('payment', __('Paid'), $format($enrollment->amount), 'done'),
            $enrollment->hasPaymentUnderReview() => self::task('payment', __('Payment proof uploaded'), __('It may take up to five business days for the organizer to confirm the payment.'), 'waiting'),
            $enrollment->waitsForPaymentGoAhead() => self::task('payment', __('Payment not open yet'), __('It is a first licence: the organizer gets in touch with you, as extra steps may be needed, then opens the payment. You get an email.'), 'waiting'),
            $enrollment->deposit_amount !== null && ! $enrollment->isDepositPaid() => self::task('payment', __('Pay the :amount deposit', ['amount' => $format($dueNow)]), __('By bank transfer, then upload the receipt.').$renewal, 'todo'),
            $enrollment->balance_due_on !== null => self::task('payment', __('Pay the balance of :amount', ['amount' => $format($dueNow)]), __('By :date, by bank transfer.', ['date' => $enrollment->balance_due_on->isoFormat('D MMMM YYYY')]), 'todo'),
            default => self::task('payment', __('Pay :amount', ['amount' => $format($dueNow)]), __('By bank transfer, then upload the receipt.').$renewal, 'todo'),
        };
    }

    /**
     * The form sections and documents of the Licence Request, as the driver fills it in.
     *
     * @return array{documents: array<int, array{label: string, state: string, tone: string}>, sections: array<int, array{label: string, state: string}>, isDriversTurn: bool}
     */
    private static function summarise(LicenceRequest $licenceRequest): array
    {
        $isChangesRequested = $licenceRequest->status === LicenceRequestStatus::ChangesRequested;

        return [
            'documents' => EnrollmentReview::summarise($licenceRequest)['documents'],
            'sections' => array_map(fn ($section): array => [
                'label' => $section->label(),
                'state' => match (true) {
                    $isChangesRequested && $licenceRequest->isSectionFlagged($section) => 'flagged',
                    $isChangesRequested, $licenceRequest->isSectionComplete($section) => 'done',
                    default => 'todo',
                },
            ], $licenceRequest->sections()),
            'isDriversTurn' => in_array($licenceRequest->status, [LicenceRequestStatus::Draft, LicenceRequestStatus::ChangesRequested], true),
        ];
    }
}
