<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ChecklistState;
use App\Enums\EnrollmentStatus;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestSection;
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
     * @param  array<int, array{key: 'licence'|'request-section'|'licence-payment'|'payment'|'race-number'|'competitor', title: string, detail: string, state: ChecklistState}>  $tasks
     * @param  ?LicenceRequest  $licenceRequest  the request in progress the Enrollment waits for, whose sections are among the tasks
     */
    private function __construct(
        public readonly array $tasks,
        public readonly ?LicenceRequest $licenceRequest,
        public readonly ?BibReservation $reservation,
        public readonly int $dueNow,
    ) {}

    /**
     * The progress of the Enrollment, with its licence, licence request, payments and reservations loaded.
     */
    public static function of(Enrollment $enrollment, User $user): self
    {
        $licenceRequest = $enrollment->licence === null && ! $enrollment->needsLicence() ? $enrollment->licenceRequest : null;
        $reservation = $enrollment->reservations->first(fn (BibReservation $reservation) => $reservation->status->holdsTheNumber());
        $dueNow = $enrollment->dueNow();

        if (! $enrollment->status->isActive()) {
            return new self([], null, $reservation, $dueNow);
        }

        $tasks = array_values(array_filter([
            $enrollment->amount > 0 ? self::paymentTask($enrollment, $dueNow) : null,
            ...$licenceRequest !== null ? self::requestTasks($licenceRequest) : [self::licenceTask($enrollment)],
            $reservation === null && $user->can('pickRaceNumber', $enrollment)
                ? self::task('race-number', __('Pick your race number'), __('Your option includes a race number for the whole championship. Pick it now: numbers are held first confirmed, first served.'), ChecklistState::ToDo)
                : null,
            $enrollment->status === EnrollmentStatus::Submitted && $enrollment->isMissingCompetitor() && $enrollment->licence !== null
                ? self::task('competitor', __('Name the competitor'), __('The driver is underage: name the competitor before the organizer confirms.'), ChecklistState::ToDo)
                : null,
        ]));

        return new self($tasks, $licenceRequest, $reservation, $dueNow);
    }

    /**
     * How many things are left for the driver, in words.
     */
    public static function leftLabel(int $count): string
    {
        return $count === 0 ? __('Nothing left for you to do.') : trans_choice('{1} 1 thing left for you|[2,*] :count things left for you', $count);
    }

    /**
     * How many tasks wait for the driver.
     */
    public function todoCount(): int
    {
        return collect($this->tasks)->filter(fn (array $task): bool => $task['state']->isForDriver())->count();
    }

    /**
     * What a list of Enrollments shows for this one: the first task waiting for the driver, or who it waits for.
     */
    public function nextStep(Enrollment $enrollment): string
    {
        $first = $this->firstTodo();

        return match (true) {
            ! $enrollment->status->isActive() => $enrollment->status->label(),
            $first !== null && $first['key'] === 'request-section' => $first['state'] === ChecklistState::ToFix ? __('Fix the licence request') : __('Complete the licence request'),
            $first !== null => $first['title'],
            $enrollment->status === EnrollmentStatus::Confirmed => $enrollment->status->label(),
            default => __('Waiting for the organizer to confirm'),
        };
    }

    /**
     * The first task waiting for the driver.
     *
     * @return ?array{key: 'licence'|'request-section'|'licence-payment'|'payment'|'race-number'|'competitor', title: string, detail: string, state: ChecklistState}
     */
    public function firstTodo(): ?array
    {
        return array_find($this->tasks, fn (array $task): bool => $task['state']->isForDriver());
    }

    /**
     * @param  'licence'|'request-section'|'licence-payment'|'payment'|'race-number'|'competitor'  $key
     * @return array{key: 'licence'|'request-section'|'licence-payment'|'payment'|'race-number'|'competitor', title: string, detail: string, state: ChecklistState}
     */
    private static function task(string $key, string $title, string $detail, ChecklistState $state): array
    {
        return ['key' => $key, 'title' => $title, 'detail' => $detail, 'state' => $state];
    }

    /**
     * The Licence enrolled, or the one to choose once the request was rejected.
     *
     * @return ?array{key: 'licence'|'request-section'|'licence-payment'|'payment'|'race-number'|'competitor', title: string, detail: string, state: ChecklistState}
     */
    private static function licenceTask(Enrollment $enrollment): ?array
    {
        $licence = $enrollment->licence;

        if ($licence !== null) {
            return self::task('licence', __('Licence'), $licence->licenceTypeLabel().' · '.$licence->number, $licence->isVerifiedOrEmitted() ? ChecklistState::Done : ChecklistState::BeingChecked);
        }

        return $enrollment->licenceRequest === null
            ? null
            : self::task('licence', __('The licence request was rejected: choose another licence.'), (string) $enrollment->licenceRequest->rejection_reason, ChecklistState::ToDo);
    }

    /**
     * The sections of the Licence Request, its own payment once the organizer set the amount, and the licence to come.
     *
     * @return array<int, array{key: 'licence'|'request-section'|'licence-payment'|'payment'|'race-number'|'competitor', title: string, detail: string, state: ChecklistState}>
     */
    private static function requestTasks(LicenceRequest $licenceRequest): array
    {
        $isVerified = in_array($licenceRequest->status, LicenceRequestStatus::verified(), true);

        return array_values(array_filter([
            ...array_map(
                fn (LicenceRequestSection $section): array => self::task('request-section', $section->label(), '', $licenceRequest->sectionState($section)),
                $licenceRequest->sections(),
            ),
            match ($licenceRequest->payment_status) {
                LicenceRequestPaymentStatus::AwaitingPrice, LicenceRequestPaymentStatus::Covered => null,
                LicenceRequestPaymentStatus::AwaitingPayment => self::task('licence-payment', __('Pay :amount for the licence', ['amount' => $licenceRequest->amountLabel()]), __('By bank transfer, then upload the receipt.'), ChecklistState::ToDo),
                LicenceRequestPaymentStatus::PaymentSubmitted => self::task('licence-payment', __('Licence payment'), __('Payment proof uploaded. The organizer will confirm it.'), ChecklistState::BeingChecked),
                LicenceRequestPaymentStatus::Paid => self::task('licence-payment', __('Licence payment'), (string) $licenceRequest->amountLabel(), ChecklistState::Done),
            },
            $isVerified ? self::task('licence', __('Licence'), __('The organizer checked everything and requests the licence once it is paid.'), ChecklistState::BeingChecked) : null,
        ]));
    }

    /**
     * @return array{key: 'licence'|'request-section'|'licence-payment'|'payment'|'race-number'|'competitor', title: string, detail: string, state: ChecklistState}
     */
    private static function paymentTask(Enrollment $enrollment, int $dueNow): array
    {
        $format = fn (int $amount) => $enrollment->currency->format($amount);
        $renewal = $enrollment->option?->covers_licence_renewal ? ' '.__('It also pays the licence.') : '';

        return match (true) {
            $enrollment->isPaymentSettled() => self::task('payment', __('Paid'), $format($enrollment->amount), ChecklistState::Done),
            $enrollment->hasPaymentUnderReview() => self::task('payment', __('Payment proof uploaded'), __('It may take up to five business days for the organizer to confirm the payment.'), ChecklistState::BeingChecked),
            $enrollment->waitsForPaymentGoAhead() => self::task('payment', __('Payment not open yet'), __('It is a first licence: the organizer gets in touch with you, as extra steps may be needed, then opens the payment. You get an email.'), ChecklistState::BeingChecked),
            $enrollment->deposit_amount !== null && ! $enrollment->isDepositPaid() => self::task('payment', __('Pay the :amount deposit', ['amount' => $format($dueNow)]), __('By bank transfer, then upload the receipt.').$renewal, ChecklistState::ToDo),
            $enrollment->balance_due_on !== null => self::task('payment', __('Pay the balance of :amount', ['amount' => $format($dueNow)]), __('By :date, by bank transfer.', ['date' => $enrollment->balance_due_on->isoFormat('D MMMM YYYY')]), ChecklistState::ToDo),
            default => self::task('payment', __('Pay :amount', ['amount' => $format($dueNow)]), __('By bank transfer, then upload the receipt.').$renewal, ChecklistState::ToDo),
        };
    }
}
