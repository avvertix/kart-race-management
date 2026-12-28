<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\BibReservationStatus;
use App\Enums\LicenceRequestDocumentStatus;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestStatus;
use App\Models\BibReservation;
use App\Models\Enrollment;
use App\Models\LicenceRequest;

/**
 * What the organizer reviewing an Enrollment sees at a glance: the checklist toward confirmation, the step that needs
 * them next, and the Licence Request the Enrollment waits for, summarised as its own review shows it.
 *
 * A checklist item is done, current when it waits for the organizer, or waiting when it waits for the driver.
 */
class EnrollmentReview
{
    /**
     * @param  array<int, array{key: string, label: string, state: 'done'|'current'|'waiting', detail: string}>  $checklist
     * @param  ?array{documents: array<int, array{label: string, state: string, tone: string}>, viewed: int, total: int, comments: int, steps: array<int, array{0: string, 1: bool, 2: bool}>}  $licenceRequest
     */
    private function __construct(
        public readonly array $checklist,
        public readonly ?string $nextStep,
        public readonly ?array $licenceRequest,
        public readonly ?BibReservation $reservation,
    ) {}

    /**
     * The review of the Enrollment, with its licence, licence request, payments and reservations loaded.
     */
    public static function of(Enrollment $enrollment): self
    {
        $licenceRequest = $enrollment->licence === null && $enrollment->licenceRequest !== null
            ? self::summarise($enrollment->licenceRequest)
            : null;
        $reservation = $enrollment->reservations->first(fn (BibReservation $reservation): bool => $reservation->status !== BibReservationStatus::Released);

        $checklist = array_values(array_filter([
            self::item('licence', __('Licence'), ...self::licenceState($enrollment, $licenceRequest)),
            self::item('payment', __('Payment'), ...self::paymentState($enrollment)),
            $enrollment->grantsBibReservation() ? self::item('race-number', __('Race number'), ...self::raceNumberState($reservation)) : null,
            $enrollment->requiresCompetitor() ? self::item('competitor', __('Competitor'), ...self::competitorState($enrollment)) : null,
        ]));

        return new self(
            $checklist,
            collect($checklist)->firstWhere('state', 'current')['key'] ?? null,
            $licenceRequest,
            $reservation,
        );
    }

    /**
     * The documents of the Licence Request with their review state, and its steps: review, payment, licence emitted.
     *
     * @return array{documents: array<int, array{label: string, state: string, tone: string}>, viewed: int, total: int, comments: int, steps: array<int, array{0: string, 1: bool, 2: bool}>}
     */
    public static function summarise(LicenceRequest $licenceRequest): array
    {
        $status = $licenceRequest->status;
        $documents = $licenceRequest->allRequiredDocuments()
            ->map(function ($required) use ($licenceRequest, $status) {
                $upload = $licenceRequest->uploadFor($required);
                [$state, $tone] = match (true) {
                    $upload === null => [__('Not uploaded yet'), 'missing'],
                    $upload->status === LicenceRequestDocumentStatus::Flagged => [__('Needs changes'), 'comment'],
                    $upload->status === LicenceRequestDocumentStatus::Accepted => [__('Viewed'), 'viewed'],
                    $status === LicenceRequestStatus::Draft => [__('Uploaded'), 'todo'],
                    default => [LicenceRequestDocumentStatus::Pending->label(), 'todo'],
                };

                return ['label' => $required->document->label(), 'state' => $state, 'tone' => $tone];
            })
            ->values();
        $isVerified = in_array($status, LicenceRequestStatus::verified(), true);
        $isPaymentSettled = $licenceRequest->isPaymentSettled();

        return [
            'documents' => $documents->all(),
            'viewed' => $documents->where('tone', 'viewed')->count(),
            'total' => $documents->count(),
            'comments' => $licenceRequest->changeRequests->whereNull('resolved_at')->count()
                + $licenceRequest->documents->where('status', LicenceRequestDocumentStatus::Flagged)->count(),
            'steps' => [
                [__('Review'), $licenceRequest->verified_at !== null, $status === LicenceRequestStatus::Submitted],
                [$licenceRequest->payment_status === LicenceRequestPaymentStatus::Covered ? __('Covered by an enrollment') : __('Payment'), $isPaymentSettled, $isVerified && ! $isPaymentSettled],
                [__('Licence emitted'), $status === LicenceRequestStatus::Emitted, $isVerified && $isPaymentSettled],
            ],
        ];
    }

    /**
     * @param  'done'|'current'|'waiting'  $state
     * @return array{key: string, label: string, state: 'done'|'current'|'waiting', detail: string}
     */
    private static function item(string $key, string $label, string $state, string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'state' => $state, 'detail' => $detail];
    }

    /**
     * @param  ?array{viewed: int, total: int}  $licenceRequest
     * @return array{0: 'done'|'current'|'waiting', 1: string}
     */
    private static function licenceState(Enrollment $enrollment, ?array $licenceRequest): array
    {
        $licence = $enrollment->licence;
        $status = $enrollment->licenceRequest?->status;

        return match (true) {
            $licence !== null && $licence->isVerifiedOrEmitted() => ['done', __('Verified')],
            $licence !== null => ['current', __('Declared, to verify')],
            $licenceRequest === null || $status === null => ['waiting', __('No licence')],
            $status === LicenceRequestStatus::Submitted => [$enrollment->licenceRequest->hasSomethingToCheck() ? 'current' : 'waiting', $enrollment->licenceRequest->hasSomethingToCheck()
                ? __(':viewed of :total documents viewed', ['viewed' => $licenceRequest['viewed'], 'total' => $licenceRequest['total']])
                : $enrollment->licenceRequest->shortLabel()],
            $status === LicenceRequestStatus::Draft => ['waiting', $enrollment->licenceRequest->shortLabel()],
            default => ['waiting', __('Licence request').': '.$status->label()],
        };
    }

    /**
     * @return array{0: 'done'|'current'|'waiting', 1: string}
     */
    private static function paymentState(Enrollment $enrollment): array
    {
        $paid = __('Paid :paid of :amount', ['paid' => $enrollment->currency->format($enrollment->paidAmount()), 'amount' => $enrollment->currency->format($enrollment->amount)]);

        return match (true) {
            $enrollment->isPaymentSettled() => ['done', $paid],
            $enrollment->hasPaymentUnderReview() => ['current', __('Payment proof to verify')],
            $enrollment->waitsForPaymentGoAhead() => ['current', __('First licence: waiting for your go-ahead')],
            default => ['waiting', $paid],
        };
    }

    /**
     * @return array{0: 'done'|'current'|'waiting', 1: string}
     */
    private static function raceNumberState(?BibReservation $reservation): array
    {
        return match (true) {
            $reservation === null => ['current', __('No number picked yet.')],
            $reservation->status === BibReservationStatus::Confirmed => ['done', $reservation->bib.' · '.$reservation->status->label()],
            default => ['current', $reservation->bib.' · '.$reservation->status->label()],
        };
    }

    /**
     * @return array{0: 'done'|'current'|'waiting', 1: string}
     */
    private static function competitorState(Enrollment $enrollment): array
    {
        return match (true) {
            $enrollment->competitorLicence !== null => ['done', $enrollment->competitorLicence->holder->fullName()],
            $enrollment->competitorParent() !== null => ['done', $enrollment->competitorParent()->fullName()],
            default => ['current', __('No competitor')],
        };
    }
}
