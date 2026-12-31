<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasLicenceType;
use App\Data\HolderData;
use App\Data\RequiredDocument;
use App\Enums\ChecklistState;
use App\Enums\EnrollmentStatus;
use App\Enums\LicenceDocument;
use App\Enums\LicenceDocumentKind;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRequestDocumentStatus;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestSection;
use App\Enums\LicenceRequestStatus;
use App\Enums\LicenceRequestTurn;
use App\Enums\LicenceRole;
use App\Support\LicenceCatalogue;
use App\Support\Payable;
use Carbon\CarbonImmutable;
use Database\Factories\LicenceRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\DataCollection;

/**
 * A request for a first licence or a renewal, made by a User for themselves or someone they act for. It is paid on its own, or by the Enrollment that covers it.
 *
 * @property string $ulid
 * @property ?int $user_id Null once the account is deleted
 * @property ?LicenceProvider $provider
 * @property ?int $validity_year
 * @property ?string $licence_type
 * @property bool $includes_competitor
 * @property ?bool $is_first_licence
 * @property ?string $previous_licence_number
 * @property ?string $previous_licence_number_hash
 * @property LicenceRequestStatus $status
 * @property ?HolderData $holder
 * @property ?DataCollection<int, HolderData> $parents
 * @property LicenceRequestPaymentStatus $payment_status
 * @property ?PaymentChannelType $payment_channel
 * @property ?int $amount
 * @property Currency $currency
 * @property ?int $priced_by
 * @property ?CarbonImmutable $priced_at
 * @property ?int $payment_confirmed_by
 * @property ?CarbonImmutable $paid_at
 * @property ?int $covering_enrollment_id
 * @property ?int $licence_id
 * @property ?CarbonImmutable $submitted_at
 * @property ?CarbonImmutable $details_saved_at
 * @property ?CarbonImmutable $details_viewed_at
 * @property ?array<int, string> $changed_sections
 * @property ?CarbonImmutable $completed_at
 * @property ?CarbonImmutable $organizers_notified_at
 * @property ?CarbonImmutable $changes_requested_at
 * @property ?CarbonImmutable $verified_at
 * @property ?CarbonImmutable $forwarded_at
 * @property ?CarbonImmutable $emitted_at
 * @property ?CarbonImmutable $rejected_at
 * @property ?CarbonImmutable $documents_pruned_at
 * @property ?string $rejection_reason
 * @property ?int $reviewed_by
 * @property int $reminders_sent
 * @property ?CarbonImmutable $reminded_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read ?User $user
 * @property-read ?Payment $latestPayment
 * @property-read ?Licence $licence
 * @property-read \Illuminate\Database\Eloquent\Collection<int, LicenceRequestDocument> $documents
 * @property-read \Illuminate\Database\Eloquent\Collection<int, LicenceRequestChangeRequest> $changeRequests
 */
class LicenceRequest extends Model implements Payable
{
    /** @use HasFactory<LicenceRequestFactory> */
    use HasFactory;

    use HasLicenceType;
    use HasUlids;

    /**
     * The age a holder comes of age, under it parents or guardians are required.
     */
    public const ADULT_AGE = 18;

    /**
     * The days without activity after which the requester gets each reminder of an unfinished request.
     */
    public const REMINDER_DAYS = [3, 7];

    /**
     * The least days between two reminders to the same requester, whichever requests they are about.
     */
    public const REMINDER_INTERVAL_DAYS = 4;

    /**
     * The minutes without a new comment after which the requester gets the organizer's comments by email.
     */
    public const COMMENTS_QUIET_MINUTES = 30;

    protected $attributes = [
        'reminders_sent' => 0,
        'includes_competitor' => false,
        'payment_status' => 'awaiting_price',
        'currency' => 'EUR',
    ];

    protected $hidden = [
        'id',
        'holder',
        'parents',
        'previous_licence_number',
        'previous_licence_number_hash',
    ];

    protected $fillable = [
        'user_id',
        'provider',
        'validity_year',
        'licence_type',
        'includes_competitor',
        'is_first_licence',
        'previous_licence_number',
        'status',
        'holder',
        'parents',
        'payment_status',
        'payment_channel',
        'amount',
        'currency',
        'priced_by',
        'priced_at',
        'payment_confirmed_by',
        'paid_at',
        'covering_enrollment_id',
        'licence_id',
        'submitted_at',
        'details_saved_at',
        'details_viewed_at',
        'changed_sections',
        'completed_at',
        'changes_requested_at',
        'verified_at',
        'forwarded_at',
        'emitted_at',
        'rejected_at',
        'documents_pruned_at',
        'rejection_reason',
        'reviewed_by',
    ];

    /**
     * The licence year a request made on the given day is for: that year, or the next one from December, when renewals open.
     */
    public static function validityYearFor(CarbonImmutable $date): int
    {
        $date = $date->setTimezone(config('races.timezone'));

        return $date->month === 12 ? $date->year + 1 : $date->year;
    }

    /**
     * The licence years a request started at the given time, now by default, can be for: the one renewals are open for,
     * and the next one while a championship of that year is open for enrollment.
     *
     * @return array<int, int>
     */
    public static function requestableYears(?CarbonImmutable $at = null): array
    {
        $at ??= now();
        $renewalYear = self::validityYearFor($at);
        $nextYear = $renewalYear + 1;

        $isNextYearOpen = Championship::query()
            ->where('enrollment->enabled', true)
            ->whereYear('start_at', $nextYear)
            ->get()
            ->contains(fn (Championship $championship) => $championship->enrollment->isOpen($at));

        return $isNextYearOpen ? [$renewalYear, $nextYear] : [$renewalYear];
    }

    /**
     * Whether the User got a reminder less than REMINDER_INTERVAL_DAYS ago, about any of their requests. Counted in
     * calendar days, as the reminders leave every morning at about the same time.
     */
    public static function wasRecentlyReminded(User $user): bool
    {
        $since = now()->setTimezone(config('races.timezone'))->startOfDay()->subDays(self::REMINDER_INTERVAL_DAYS - 1);

        return self::query()->requestedBy($user)->where('reminded_at', '>=', $since->utc())->exists();
    }

    /**
     * Get the columns that should receive a unique identifier.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * The User who made the request.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Let the Enrollment pay the request, as its option covers the licence renewal, when the request's own payment is
     * not made nor covered yet. Call it inside a transaction.
     */
    public function coverWith(Enrollment $enrollment): void
    {
        $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->covering_enrollment_id !== null || ! in_array($locked->payment_status, [LicenceRequestPaymentStatus::AwaitingPrice, LicenceRequestPaymentStatus::AwaitingPayment], true)) {
            return;
        }

        $locked->update([
            'covering_enrollment_id' => $enrollment->getKey(),
            'payment_status' => LicenceRequestPaymentStatus::Covered,
        ]);

        $this->setRawAttributes($locked->getAttributes(), true);
    }

    /**
     * Return the request to its own payment when the Enrollment covering it no longer does: to be priced by the
     * organizer, or paid at the amount already set. Call it inside a transaction.
     */
    public function uncover(): void
    {
        $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

        $locked->update([
            'covering_enrollment_id' => null,
            'payment_status' => $locked->amount === null ? LicenceRequestPaymentStatus::AwaitingPrice : LicenceRequestPaymentStatus::AwaitingPayment,
        ]);

        $this->setRawAttributes($locked->getAttributes(), true);
    }

    /**
     * The Enrollment whose option covers the renewal.
     *
     * @return BelongsTo<Enrollment, $this>
     */
    public function coveringEnrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'covering_enrollment_id');
    }

    /**
     * The Enrollments waiting for the request, or that did.
     *
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * The payment proofs, including the rejected ones.
     *
     * @return MorphMany<Payment, $this>
     */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    /**
     * @return MorphOne<Payment, $this>
     */
    public function latestPayment(): MorphOne
    {
        return $this->morphOne(Payment::class, 'payable')->latestOfMany();
    }

    /**
     * The Licence created on emission.
     *
     * @return BelongsTo<Licence, $this>
     */
    public function licence(): BelongsTo
    {
        return $this->belongsTo(Licence::class);
    }

    /**
     * @return HasMany<LicenceRequestDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(LicenceRequestDocument::class);
    }

    /**
     * @return HasMany<LicenceRequestChangeRequest, $this>
     */
    public function changeRequests(): HasMany
    {
        return $this->hasMany(LicenceRequestChangeRequest::class);
    }

    /**
     * The parents or guardians entered, in order.
     *
     * @return array<int, HolderData>
     */
    public function parentHolders(): array
    {
        return array_values($this->parents?->all() ?? []);
    }

    /**
     * Whether the holder is underage on the request date: the day the holder was first saved, today before that.
     */
    public function isUnderage(): bool
    {
        if ($this->holder === null) {
            return false;
        }

        $requestDate = $this->submitted_at ?? now();

        return CarbonImmutable::parse($this->holder->birth_date)->diffInYears($requestDate) < self::ADULT_AGE;
    }

    /**
     * The sections of the form, parents only for an underage holder.
     *
     * @return array<int, LicenceRequestSection>
     */
    public function sections(): array
    {
        return array_values(array_filter(
            LicenceRequestSection::cases(),
            fn (LicenceRequestSection $section): bool => $section !== LicenceRequestSection::Parents || $this->isUnderage(),
        ));
    }

    /**
     * The documents of the given kind the request asks for: the holder's, plus an identity document for each parent of an
     * underage holder. Underage-only documents are asked only for underage holders, each provider may skip some, and
     * mechanics skip the medical certificate, see LicenceDocument::isAskedBy() and LicenceDocument::isAskedFor().
     *
     * @return Collection<int, RequiredDocument>
     */
    public function requiredDocuments(LicenceDocumentKind $kind): Collection
    {
        $isUnderage = $this->isUnderage();
        $parentCount = $this->requiredParentCount();
        $role = LicenceCatalogue::find($this->provider, $this->licence_type)?->role;

        return collect(LicenceDocument::cases())
            ->filter(fn (LicenceDocument $document): bool => $document->kind() === $kind
                && $document->isAskedBy($this->provider)
                && $document->isAskedFor($role)
                && ($isUnderage || ! $document->isUnderageOnly()))
            ->flatMap(fn (LicenceDocument $document): array => [
                new RequiredDocument($document),
                ...($document->isAlsoForEachParent() && $parentCount > 0
                    ? array_map(fn (int $index): RequiredDocument => new RequiredDocument($document, $index), range(0, $parentCount - 1))
                    : []),
            ])
            ->values();
    }

    /**
     * Every document and signed form the request asks for.
     *
     * @return Collection<int, RequiredDocument>
     */
    public function allRequiredDocuments(): Collection
    {
        return $this->requiredDocuments(LicenceDocumentKind::Upload)
            ->merge($this->requiredDocuments(LicenceDocumentKind::SignedForm))
            ->values();
    }

    /**
     * Whether the organizer marked every document and signed form the request asks for as viewed.
     */
    public function isEveryDocumentViewed(): bool
    {
        return $this->allRequiredDocuments()
            ->every(fn (RequiredDocument $required): bool => $this->uploadFor($required)?->status === LicenceRequestDocumentStatus::Accepted);
    }

    /**
     * The uploaded file for a required document, if any.
     */
    public function uploadFor(RequiredDocument $required): ?LicenceRequestDocument
    {
        return $this->documents->first(fn (LicenceRequestDocument $document): bool => $document->document === $required->document
            && $document->parent_index === $required->parentIndex);
    }

    /**
     * Whether the section has everything the organizer needs. A holder filled in from another licence counts only once the
     * requester checked and saved it, declaring that the details and documents are true.
     */
    public function isSectionComplete(LicenceRequestSection $section): bool
    {
        return match ($section) {
            LicenceRequestSection::Licence => $this->isOfEnabledType() && ($this->isFirstLicence() || filled($this->previous_licence_number)),
            LicenceRequestSection::Holder => $this->holder !== null && $this->status !== LicenceRequestStatus::Draft,
            LicenceRequestSection::Parents => ! $this->isUnderage() || count($this->parentHolders()) > 0,
            LicenceRequestSection::Documents => $this->hasRequiredUploads(LicenceDocumentKind::Upload),
            LicenceRequestSection::Forms => $this->hasRequiredUploads(LicenceDocumentKind::SignedForm),
        };
    }

    /**
     * Whether the holder had no licence last year. False also until the requester answers, see needsFirstLicenceAnswer().
     */
    public function isFirstLicence(): bool
    {
        return $this->is_first_licence === true;
    }

    /**
     * Whether the requester still has to say if the holder had a licence last year.
     */
    public function needsFirstLicenceAnswer(): bool
    {
        return $this->status === LicenceRequestStatus::Draft && $this->is_first_licence === null && blank($this->previous_licence_number);
    }

    /**
     * The sections still missing something before the request can be verified.
     *
     * @return array<int, LicenceRequestSection>
     */
    public function missingSections(): array
    {
        return array_values(array_filter(
            $this->sections(),
            fn (LicenceRequestSection $section): bool => ! $this->isSectionComplete($section),
        ));
    }

    /**
     * @throws ValidationException listing the sections still missing something
     */
    public function ensureNothingIsMissing(): void
    {
        $missing = $this->missingSections();

        if ($missing === []) {
            return;
        }

        throw ValidationException::withMessages([
            'request' => __('Still missing: :sections.', [
                'sections' => collect($missing)->map(fn (LicenceRequestSection $section): string => $section->label())->join(', '),
            ]),
        ]);
    }

    /**
     * Mark the open change requests of the section as resolved, once the requester saved it.
     */
    public function resolveChangeRequests(LicenceRequestSection $section): void
    {
        $this->changeRequests()
            ->where('section', $section)
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);

        $this->unsetRelation('changeRequests');
    }

    /**
     * Whether the organizer flagged the section: an open change request, or a flagged document or form in it.
     */
    public function isSectionFlagged(LicenceRequestSection $section): bool
    {
        $hasOpenChangeRequest = $this->changeRequests
            ->contains(fn (LicenceRequestChangeRequest $changeRequest): bool => $changeRequest->section === $section && $changeRequest->resolved_at === null);

        if ($hasOpenChangeRequest) {
            return true;
        }

        $kind = $section->documentKind();

        return $kind !== null && $this->documents->contains(fn (LicenceRequestDocument $document): bool => $document->document->kind() === $kind && $document->status === LicenceRequestDocumentStatus::Flagged);
    }

    /**
     * How the section stands on the requester's checklist.
     */
    public function sectionState(LicenceRequestSection $section): ChecklistState
    {
        $kind = $section->documentKind();

        return match (true) {
            ! $this->status->isEditableByRequester() => ChecklistState::Done,
            $this->isSectionFlagged($section) => ChecklistState::ToFix,
            ! $this->isSectionComplete($section) => ChecklistState::ToDo,
            $this->status === LicenceRequestStatus::Draft => ChecklistState::Done,
            $kind === null => $this->details_viewed_at !== null ? ChecklistState::Done : ChecklistState::BeingChecked,
            default => $this->requiredDocuments($kind)->every(fn (RequiredDocument $required): bool => $this->uploadFor($required)?->status === LicenceRequestDocumentStatus::Accepted)
                ? ChecklistState::Done
                : ChecklistState::BeingChecked,
        };
    }

    /**
     * How many sections wait for the requester.
     */
    public function sectionsForDriver(): int
    {
        return collect($this->sections())->filter(fn (LicenceRequestSection $section): bool => $this->sectionState($section)->isForDriver())->count();
    }

    /**
     * How the document stands on the requester's checklist.
     */
    public function documentState(RequiredDocument $required): ChecklistState
    {
        return match ($this->uploadFor($required)?->status) {
            null => ChecklistState::ToDo,
            LicenceRequestDocumentStatus::Flagged => ChecklistState::ToFix,
            LicenceRequestDocumentStatus::Accepted => ChecklistState::Done,
            LicenceRequestDocumentStatus::Pending => $this->status === LicenceRequestStatus::Submitted ? ChecklistState::BeingChecked : ChecklistState::Done,
        };
    }

    /**
     * Whether the licence, the holder and the parents are filled in without a comment to fix.
     */
    public function areDetailsReady(): bool
    {
        return collect($this->sections())
            ->filter(fn (LicenceRequestSection $section): bool => $section->documentKind() === null)
            ->every(fn (LicenceRequestSection $section): bool => $this->isSectionComplete($section) && ! $this->isSectionFlagged($section));
    }

    /**
     * What tells apart the details the organizer is looking at from those the requester saved meanwhile.
     */
    public function detailsFingerprint(): string
    {
        return hash('sha256', (string) json_encode([
            $this->provider,
            $this->licence_type,
            $this->includes_competitor,
            $this->is_first_licence,
            $this->previous_licence_number,
            $this->holder?->toArray(),
            array_map(fn (HolderData $parent): array => $parent->toArray(), $this->parentHolders()),
        ]));
    }

    /**
     * Whether the details wait for the organizer: filled in, and not viewed since they were last saved.
     */
    public function hasDetailsToCheck(): bool
    {
        return $this->status === LicenceRequestStatus::Submitted && $this->details_viewed_at === null && $this->areDetailsReady();
    }

    /**
     * The uploads waiting for the organizer.
     *
     * @return Collection<int, LicenceRequestDocument>
     */
    public function documentsToCheck(): Collection
    {
        return $this->status === LicenceRequestStatus::Submitted
            ? $this->allRequiredDocuments()
                ->map(fn (RequiredDocument $required): ?LicenceRequestDocument => $this->uploadFor($required))
                ->filter(fn (?LicenceRequestDocument $upload): bool => $upload?->status === LicenceRequestDocumentStatus::Pending)
                ->values()
            : collect();
    }

    /**
     * Whether the organizer can verify the request: nothing missing or commented, the details and every document viewed.
     */
    public function isReadyToVerify(): bool
    {
        return $this->status === LicenceRequestStatus::Submitted
            && $this->missingSections() === []
            && $this->hasResolvedAllChanges()
            && $this->details_viewed_at !== null
            && $this->isEveryDocumentViewed();
    }

    /**
     * Whether the organizer has something to do before verifying: a detail or document to check, or the verification.
     */
    public function hasSomethingToCheck(): bool
    {
        return $this->hasDetailsToCheck() || $this->documentsToCheck()->isNotEmpty() || $this->isReadyToVerify();
    }

    /**
     * Whether the requester still has something to fill in, upload or fix.
     */
    public function hasRequesterToDo(): bool
    {
        return $this->status->isEditableByRequester() && ($this->missingSections() !== [] || ! $this->hasResolvedAllChanges());
    }

    /**
     * Whether the organizer has to check the request or emit the licence.
     */
    public function isAwaitingOrganizer(): bool
    {
        return in_array($this->status, LicenceRequestStatus::verified(), true) || $this->hasSomethingToCheck();
    }

    /**
     * Who the request waits for: the organizer as soon as there is something to check, even when more is missing, and
     * the requester otherwise, also for the payment of a verified one.
     */
    public function turn(): LicenceRequestTurn
    {
        $isForOrganizer = in_array($this->status, LicenceRequestStatus::verified(), true)
            ? $this->isPaymentSettled() || $this->payment_status === LicenceRequestPaymentStatus::PaymentSubmitted
            : $this->hasSomethingToCheck();

        return $isForOrganizer ? LicenceRequestTurn::Organizer : LicenceRequestTurn::Requester;
    }

    /**
     * Whether the request was never complete: the requester can still delete it.
     */
    public function isUnfinished(): bool
    {
        return $this->status->isEditableByRequester() && $this->completed_at === null;
    }

    /**
     * The state of the request as the organizer sees it.
     */
    public function organizerLabel(): string
    {
        return trans("licences.request_status.{$this->organizerState()}");
    }

    /**
     * The state naming the request too, where the state alone could be read as the Enrollment's.
     */
    public function subjectLabel(): string
    {
        return trans("licences.request_status_with_subject.{$this->organizerState()}");
    }

    /**
     * The state where a heading already says it is about the licence.
     */
    public function shortLabel(): string
    {
        return trans("licences.request_status_short.{$this->organizerState()}");
    }

    /**
     * The state of the request as the requester sees it.
     */
    public function requesterLabel(): string
    {
        return match (true) {
            $this->status === LicenceRequestStatus::Forwarded => trans('licences.request_status.sent_to_provider'),
            ! $this->status->isEditableByRequester() => $this->status->label(),
            ! $this->hasResolvedAllChanges() => ChecklistState::ToFix->label(),
            $this->hasRequesterToDo() => trans('licences.request_status.draft'),
            default => ChecklistState::BeingChecked->label(),
        };
    }

    /**
     * The holder's name, or when the request was started while it has none, to tell such requests apart.
     */
    public function displayName(): string
    {
        return $this->holder?->fullName() ?? (string) __('No driver yet, started on :date', [
            'date' => $this->created_at->setTimezone(config('races.timezone'))->isoFormat('D MMMM YYYY, HH:mm'),
        ]);
    }

    /**
     * @throws ValidationException when an Enrollment waits for the request and its championship no longer accepts it
     */
    public function ensureFitsEnrollments(): void
    {
        $this->enrollments()->active()->with('championship')->get()->each(function (Enrollment $enrollment): void {
            if (self::query()->whereKey($this->getKey())->enrollableIn($enrollment->championship)->doesntExist()) {
                throw ValidationException::withMessages(['request' => __('The request no longer fits :championship, where it is enrolled: check the licence type and the year.', ['championship' => $enrollment->championship->title])]);
            }
        });
    }

    /**
     * Remove the uploads the request no longer asks for, e.g. the second parent was removed, the holder is an adult, or
     * the chosen provider needs no delegation.
     */
    public function forgetUploadsNoLongerAskedFor(): void
    {
        $required = $this->allRequiredDocuments();

        $this->documents()
            ->get()
            ->reject(fn (LicenceRequestDocument $document) => $required->contains(
                fn (RequiredDocument $item): bool => $item->document === $document->document && $item->parentIndex === $document->parent_index,
            ))
            ->each(fn (LicenceRequestDocument $document) => $document->deleteWithFile());

        $this->unsetRelation('documents');
    }

    /**
     * Lock the request for a change by its requester, ensuring the organizer didn't verify or close it meanwhile. Call it
     * inside a transaction.
     *
     * @throws ValidationException when the request can no longer change
     */
    public function lockForRequester(): self
    {
        $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

        if (! $locked->status->isEditableByRequester()) {
            throw ValidationException::withMessages(['request' => __('The organizer already verified or closed the request: it can no longer change.')]);
        }

        return $locked;
    }

    /**
     * Lock the request for an organizer's action, ensuring it is in one of the given statuses. The first action records
     * who checks it.
     *
     * @param  array<int, LicenceRequestStatus>  $statuses
     *
     * @throws ValidationException when the request is not in one of the statuses
     */
    public function lockForReview(array $statuses, User $organizer, string $message): self
    {
        $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

        if (! in_array($locked->status, $statuses, true)) {
            throw ValidationException::withMessages(['request' => $message]);
        }

        if ($locked->reviewed_by === null) {
            $locked->update(['reviewed_by' => $organizer->getKey()]);
        }

        return $locked;
    }

    /**
     * The Licence with the same previous number managed by another User, if any: a hint the request may be for someone else's licence.
     */
    public function previousLicenceOfAnotherUser(): ?Licence
    {
        if ($this->previous_licence_number_hash === null) {
            return null;
        }

        return Licence::query()
            ->where('number_hash', $this->previous_licence_number_hash)
            ->where('provider', $this->provider)
            ->where('user_id', '!=', $this->user_id)
            ->latest('validity_year')
            ->first();
    }

    /**
     * Whether the requester can upload the file or replace it: until the organizer verifies the request, except a file
     * marked as viewed.
     */
    public function canReplaceUpload(?LicenceRequestDocument $upload): bool
    {
        return $this->status->isEditableByRequester() && $upload?->status !== LicenceRequestDocumentStatus::Accepted;
    }

    /**
     * Whether every change request is resolved and no document is still flagged.
     */
    public function hasResolvedAllChanges(): bool
    {
        return collect(LicenceRequestSection::cases())
            ->doesntContain(fn (LicenceRequestSection $section): bool => $this->isSectionFlagged($section));
    }

    /**
     * The organizer's comments still to fix, each with what it is about.
     *
     * @return Collection<int, non-falsy-string>
     */
    public function openComments(): Collection
    {
        return $this->changeRequests->whereNull('resolved_at')->toBase()
            ->map(fn (LicenceRequestChangeRequest $changeRequest): string => $changeRequest->section->label().': '.$changeRequest->note)
            ->concat($this->documents->where('status', LicenceRequestDocumentStatus::Flagged)->toBase()
                ->map(fn (LicenceRequestDocument $document): string => $document->document->label().': '.$document->note))
            ->values();
    }

    /**
     * What the requester still has to fill in, upload or fix, by name.
     *
     * @return array<int, string>
     */
    public function toDoLabels(): array
    {
        $labels = collect($this->sections())
            ->filter(fn (LicenceRequestSection $section): bool => $this->sectionState($section)->isForDriver())
            ->flatMap(function (LicenceRequestSection $section): array {
                $kind = $section->documentKind();

                $documents = $kind === null ? [] : $this->requiredDocuments($kind)
                    ->filter(fn (RequiredDocument $required): bool => in_array($this->uploadFor($required)?->status, [null, LicenceRequestDocumentStatus::Flagged], true))
                    ->map(fn (RequiredDocument $required): string => $required->document->label())
                    ->all();

                return $documents === [] ? [$section->label()] : $documents;
            });

        return $labels->unique()->values()->all();
    }

    /**
     * When the requester last added or changed something the organizer still has to check, null when nothing.
     */
    public function newsForOrganizersAt(): ?CarbonImmutable
    {
        return collect([
            $this->hasDetailsToCheck() ? $this->details_saved_at : null,
            $this->documentsToCheck()->max('uploaded_at'),
        ])->filter()->max();
    }

    /**
     * Whether something to check arrived since the organizers were last told.
     */
    public function hasNewsForOrganizers(): bool
    {
        $newsAt = $this->newsForOrganizersAt();

        return $newsAt !== null && ($this->organizers_notified_at === null || $newsAt->greaterThan($this->organizers_notified_at));
    }

    /**
     * Record that the organizers were told, without counting it as activity.
     */
    public function markOrganizersNotified(): void
    {
        self::withoutTimestamps(fn () => $this->forceFill(['organizers_notified_at' => now()])->save());
    }

    /**
     * Whether the open comments are to send to the requester: some are newer than the last email, and none was added in
     * the last minutes, so one email covers them all.
     */
    public function hasCommentsToSend(): bool
    {
        if ($this->status !== LicenceRequestStatus::Submitted) {
            return false;
        }

        $lastCommentAt = collect([
            $this->changeRequests->whereNull('resolved_at')->max('created_at'),
            $this->documents->where('status', LicenceRequestDocumentStatus::Flagged)->max('updated_at'),
        ])->filter()->max();

        return $lastCommentAt !== null
            && $lastCommentAt->lessThanOrEqualTo(now()->subMinutes(self::COMMENTS_QUIET_MINUTES))
            && ($this->changes_requested_at === null || $lastCommentAt->greaterThan($this->changes_requested_at));
    }

    /**
     * Where the requester follows the request: the page of the only Enrollment of theirs waiting for it, which has the
     * same checklist, or the request's own.
     */
    public function requesterUrl(): string
    {
        $enrollments = $this->status->isClosed()
            ? collect()
            : $this->enrollments()->active()->where('user_id', $this->user_id)->take(2)->get();

        return $enrollments->count() === 1
            ? route('my-enrollments.show', $enrollments->sole())
            : route('licence-requests.show', $this);
    }

    /**
     * When the requester last worked on the request or enrolled with it, or the organizer last commented on it. The
     * organizer checking what is already there does not count.
     */
    public function lastActivityAt(): CarbonImmutable
    {
        return collect([
            $this->created_at,
            $this->details_saved_at,
            $this->documents->max('uploaded_at'),
            $this->documents->where('status', LicenceRequestDocumentStatus::Flagged)->max('updated_at'),
            $this->changeRequests->max('created_at'),
            $this->enrollments->max('created_at'),
        ])->filter()->max();
    }

    /**
     * Which reminder is due, 1 for the first: null when none is, or it was already sent since the last activity. A
     * request left alone for longer gets only the last one.
     */
    public function dueReminder(): ?int
    {
        $lastActivityAt = $this->lastActivityAt();

        $due = collect(self::REMINDER_DAYS)->filter(fn (int $days): bool => $lastActivityAt->lessThanOrEqualTo(now()->subDays($days)))->count();

        $sent = $this->reminded_at?->greaterThan($lastActivityAt) === true ? $this->reminders_sent : 0;

        return $due > $sent ? $due : null;
    }

    /**
     * Record the due reminder as sent, without counting it as activity.
     */
    public function markReminded(): void
    {
        $reminder = $this->dueReminder() ?? $this->reminders_sent;

        self::withoutTimestamps(fn () => $this->forceFill(['reminders_sent' => $reminder, 'reminded_at' => now()])->save());
    }

    /**
     * The requests their requester can still change; whether they have something to do is in hasRequesterToDo(). Not the
     * ones for a past year, nor those whose Enrollments were all withdrawn or rejected.
     *
     * @param  Builder<LicenceRequest>  $query
     */
    public function scopeOpenToRequester(Builder $query): void
    {
        $query
            ->whereIn('status', [LicenceRequestStatus::Draft, LicenceRequestStatus::Submitted])
            ->whereHas('user')
            ->where(fn (Builder $query) => $query
                ->whereNull('validity_year')
                ->orWhere('validity_year', '>=', now()->setTimezone(config('races.timezone'))->year))
            ->where(fn (Builder $query) => $query
                ->whereDoesntHave('enrollments')
                ->orWhereHas('enrollments', fn (Builder $query) => $query->where('status', EnrollmentStatus::Submitted)));
    }

    /**
     * Whether the requester still has to pay: the amount is not set yet, or no proof was uploaded for it.
     */
    public function needsPayment(): bool
    {
        return in_array($this->payment_status, [LicenceRequestPaymentStatus::AwaitingPrice, LicenceRequestPaymentStatus::AwaitingPayment], true);
    }

    /**
     * Whether nothing is left to pay: the organizer confirmed the payment, or it is covered by an Enrollment whose option
     * covers the renewal, once that Enrollment's deposit is paid (or its full amount, without a deposit).
     */
    public function isPaymentSettled(): bool
    {
        return match ($this->payment_status) {
            LicenceRequestPaymentStatus::Paid => true,
            LicenceRequestPaymentStatus::Covered => $this->coveringEnrollment?->isDepositPaid() === true,
            default => false,
        };
    }

    /**
     * Whether the organizer can still set the amount: not covered by an Enrollment, and no payment proof ever uploaded.
     */
    public function canBePriced(): bool
    {
        return in_array($this->payment_status, [LicenceRequestPaymentStatus::AwaitingPrice, LicenceRequestPaymentStatus::AwaitingPayment], true)
            && $this->payments()->doesntExist();
    }

    /**
     * The amount to pay, null until the organizer sets it.
     */
    public function amountLabel(): ?string
    {
        return $this->amount === null ? null : $this->currency->format($this->amount);
    }

    public function lockAwaitingProof(string $errorKey): self
    {
        return $this->lockAwaitingPayment($errorKey);
    }

    public function lockAwaitingPayment(string $errorKey): self
    {
        $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->payment_status !== LicenceRequestPaymentStatus::AwaitingPayment) {
            throw ValidationException::withMessages([
                $errorKey => $locked->payment_status === LicenceRequestPaymentStatus::AwaitingPrice
                    ? __('The organizer has not set the amount yet.')
                    : __('The request is not awaiting a payment.'),
            ]);
        }

        if ($locked->status->isClosed()) {
            throw ValidationException::withMessages([$errorKey => __('The request is closed.')]);
        }

        return $locked;
    }

    public function markPaymentSubmitted(): void
    {
        $this->update(['payment_status' => LicenceRequestPaymentStatus::PaymentSubmitted]);
    }

    /**
     * Only the requests made by the given User.
     *
     * @param  Builder<self>  $query
     */
    public function scopeRequestedBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->getKey());
    }

    /**
     * Only the drafts without any detail or document yet, whoever they turn out to be for.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNotStarted(Builder $query): void
    {
        $query->where('status', LicenceRequestStatus::Draft)
            ->whereNull('licence_type')
            ->whereNull('holder')
            ->whereNull('previous_licence_number_hash')
            ->whereDoesntHave('documents');
    }

    /**
     * Only the requests the organizer lists by default, see LicenceRequestStatus::toProcess().
     *
     * @param  Builder<self>  $query
     */
    public function scopeToProcess(Builder $query): void
    {
        $query->whereIn('status', LicenceRequestStatus::toProcess());
    }

    /**
     * Only the requests not emitted or rejected yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNotIn('status', [LicenceRequestStatus::Emitted, LicenceRequestStatus::Rejected]);
    }

    /**
     * Only the requests an Enrollment in the championship can wait for: drafts included, not emitted nor rejected, for a
     * driver licence valid in its year, from any provider.
     *
     * @param  Builder<self>  $query
     */
    public function scopeEnrollableIn(Builder $query, Championship $championship): void
    {
        $query->open()
            ->where('validity_year', $championship->start_at->year)
            ->where(fn (Builder $query) => $query->whereNull('licence_type')->orWhere(fn (Builder $query) => $query->forDriverLicence()));
    }

    /**
     * Only the requests for a driver Licence Type the instance handles, retired types included.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForDriverLicence(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            foreach (LicenceProvider::cases() as $provider) {
                $query->orWhere(fn (Builder $query) => $query
                    ->where('provider', $provider)
                    ->whereIn('licence_type', LicenceCatalogue::types($provider, withInactive: true)->where('role', LicenceRole::Driver)->pluck('code')->all()));
            }
        });
    }

    /**
     * Only the requests whose documents are past the retention period and not deleted yet: emitted ones once the year
     * after the Licence's validity year ends, in the races' timezone, and rejected ones 12 months after rejection.
     *
     * @param  Builder<self>  $query
     */
    public function scopePastDocumentRetention(Builder $query): void
    {
        $now = now();
        $lastExpiredValidityYear = $now->setTimezone(config('races.timezone'))->year - 2;

        $query
            ->whereNull('documents_pruned_at')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->where('status', LicenceRequestStatus::Emitted)
                    ->whereHas('licence', fn (Builder $query) => $query->where('validity_year', '<=', $lastExpiredValidityYear)))
                ->orWhere(fn (Builder $query) => $query
                    ->where('status', LicenceRequestStatus::Rejected)
                    ->where('rejected_at', '<=', $now->subYear())));
    }

    protected static function booted(): void
    {
        static::saving(function (LicenceRequest $licenceRequest): void {
            if ($licenceRequest->isDirty('previous_licence_number')) {
                $licenceRequest->previous_licence_number_hash = $licenceRequest->previous_licence_number === null
                    ? null
                    : Licence::hashNumber($licenceRequest->previous_licence_number);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reminders_sent' => 'integer',
            'reminded_at' => 'datetime',
            'provider' => LicenceProvider::class,
            'validity_year' => 'integer',
            'includes_competitor' => 'boolean',
            'is_first_licence' => 'boolean',
            'previous_licence_number' => 'encrypted',
            'status' => LicenceRequestStatus::class,
            'holder' => HolderData::class.':encrypted',
            'parents' => DataCollection::class.':'.HolderData::class.',encrypted',
            'payment_status' => LicenceRequestPaymentStatus::class,
            'payment_channel' => PaymentChannelType::class,
            'amount' => 'integer',
            'currency' => Currency::class,
            'priced_at' => 'datetime',
            'paid_at' => 'datetime',
            'submitted_at' => 'datetime',
            'details_saved_at' => 'datetime',
            'details_viewed_at' => 'datetime',
            'changed_sections' => 'array',
            'completed_at' => 'datetime',
            'organizers_notified_at' => 'datetime',
            'changes_requested_at' => 'datetime',
            'verified_at' => 'datetime',
            'forwarded_at' => 'datetime',
            'emitted_at' => 'datetime',
            'rejected_at' => 'datetime',
            'documents_pruned_at' => 'datetime',
        ];
    }

    /**
     * The parents or guardians whose identity document is asked for: those entered for an underage holder, at least one
     * even before they are entered, so their document can be uploaded in any order.
     */
    private function requiredParentCount(): int
    {
        return $this->isUnderage() ? max(1, count($this->parentHolders())) : 0;
    }

    /**
     * The key of the state's name for the organizer: a submitted request is to check, or waits for the requester.
     */
    private function organizerState(): string
    {
        return match (true) {
            $this->status !== LicenceRequestStatus::Submitted => $this->status->value,
            $this->hasSomethingToCheck() => 'to_check',
            default => 'waiting_requester',
        };
    }

    private function hasRequiredUploads(LicenceDocumentKind $kind): bool
    {
        return $this->requiredDocuments($kind)
            ->every(fn (RequiredDocument $required): bool => $this->uploadFor($required) !== null);
    }
}
