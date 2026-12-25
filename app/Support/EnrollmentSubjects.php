<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Enrollments\KeepReservedRaceNumber;
use App\Actions\Enrollments\PickRaceNumber;
use App\Actions\Enrollments\SubmitEnrollment;
use App\Actions\TransferParticipationLicence;
use App\Models\Championship;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The choices of what to enroll in a championship, as `subject` values of the enrollment forms.
 */
class EnrollmentSubjects
{
    /**
     * What the User can enroll: their driver Licences and open Licence Requests for the championship that are not
     * enrolled yet, then the renewal of their earlier Licences of the Drivers not among those, of the Drivers they
     * linked from earlier races (see TransferParticipationLicence::candidates()), and of a licence not on the platform.
     * Each with whether the Driver is underage and the race number the Licence already holds, or that a renewal keeps,
     * and how the forms show it: its group (`ready`, `waiting`, `renewal` or `other`), the Driver's name and a detail
     * line.
     *
     * @return Collection<int, array{value: string, label: string, kind: string, group: string, name: string, detail: string, category: ?int, underage: bool, parentCompetitor: bool, asksFirstLicence: bool, isFirstLicence: bool, heldBib: ?int}>
     */
    public static function for(User $user, Championship $championship): Collection
    {
        $active = $championship->enrollments()->active()->get(['licence_id', 'licence_request_id']);

        $licences = Licence::query()
            ->managedBy($user)
            ->enrollableIn($championship)
            ->whereNotIn('id', $active->pluck('licence_id')->filter()->all())
            ->with('licenceRequest')
            ->orderBy('id')
            ->get()
            ->map(fn (Licence $licence): array => [
                'value' => 'licence:'.$licence->ulid,
                'label' => $licence->holder->fullName().' · '.$licence->licenceTypeLabel().' · '.$licence->number,
                'kind' => 'licence',
                'group' => 'ready',
                'name' => $licence->holder->fullName(),
                'detail' => $licence->licenceTypeLabel().' · '.$licence->number,
                'category' => $licence->race_licence_category?->value,
                'underage' => $championship->requiresCompetitorFor($licence->holder),
                'parentCompetitor' => SubmitEnrollment::hasParentAsCompetitor($licence),
                'asksFirstLicence' => false,
                'isFirstLicence' => false,
                'heldBib' => PickRaceNumber::reservationHeldBy($championship, $licence)?->bib,
            ]);

        $licenceRequests = LicenceRequest::query()
            ->requestedBy($user)
            ->enrollableIn($championship)
            ->whereNotIn('id', $active->pluck('licence_request_id')->filter()->all())
            ->latest()
            ->get()
            ->map(fn (LicenceRequest $licenceRequest): array => [
                'value' => 'licence_request:'.$licenceRequest->ulid,
                'label' => collect([$licenceRequest->holder?->fullName(), $licenceRequest->licenceTypeLabel(), (string) __('Licence request: the enrollment waits for the licence')])->filter()->join(' · '),
                'kind' => 'licence',
                'group' => 'waiting',
                'name' => $licenceRequest->holder?->fullName() ?? (string) __('Holder not filled in yet'),
                'detail' => collect([$licenceRequest->licenceTypeLabel(), $licenceRequest->status->requesterLabel()])->filter()->join(' · '),
                'category' => $licenceRequest->licenceTypeData()?->raceLicenceCategory?->value,
                'underage' => $licenceRequest->holder !== null && $championship->requiresCompetitorFor($licenceRequest->holder),
                'parentCompetitor' => true,
                'asksFirstLicence' => $licenceRequest->needsFirstLicenceAnswer(),
                'isFirstLicence' => $licenceRequest->isFirstLicence(),
                'heldBib' => KeepReservedRaceNumber::find($championship, KeepReservedRaceNumber::provenLicenceHash($licenceRequest))?->bib,
            ]);

        $subjects = $licences->toBase()->concat($licenceRequests->toBase());

        $year = $championship->start_at->year;

        $coveredHolders = Licence::query()->managedBy($user)->enrollableIn($championship)->get()->map(fn (Licence $licence) => $licence->holder->identityKey())
            ->concat(LicenceRequest::query()->requestedBy($user)->enrollableIn($championship)->get()->map(fn (LicenceRequest $licenceRequest) => $licenceRequest->holder?->identityKey()))
            ->filter()
            ->all();

        $renewable = Licence::query()
            ->managedBy($user)
            ->renewableFor($championship)
            ->orderByDesc('validity_year')
            ->get()
            ->unique(fn (Licence $licence) => $licence->holder->identityKey())
            ->reject(fn (Licence $licence): bool => in_array($licence->holder->identityKey(), $coveredHolders, true));

        $renewals = $renewable->map(fn (Licence $licence): array => [
            'value' => 'renew:'.$licence->ulid,
            'label' => __('Renew for :year', ['year' => $year]).' · '.$licence->holder->fullName().' · '.$licence->licenceTypeLabel().' · '.$licence->number,
            'kind' => 'renewal',
            'group' => 'renewal',
            'name' => $licence->holder->fullName(),
            'detail' => collect([(string) __('Licence :number', ['number' => $licence->number]), $licence->licenceTypeLabel(), (string) __('renews for :year', ['year' => $year])])->filter()->join(' · '),
            'category' => $licence->race_licence_category?->value,
            'underage' => $championship->requiresCompetitorFor($licence->holder),
            'parentCompetitor' => true,
            'asksFirstLicence' => false,
            'isFirstLicence' => false,
            'heldBib' => KeepReservedRaceNumber::find($championship, KeepReservedRaceNumber::provenLicenceHash($licence))?->bib,
        ]);

        $renewedHolders = [...$coveredHolders, ...$renewable->map(fn (Licence $licence) => $licence->holder->identityKey())->all()];

        $raceRenewals = TransferParticipationLicence::candidates($user)
            ->filter(fn (Participant $participation): bool => TransferParticipationLicence::validityYear($participation) < $year)
            ->map(fn (Participant $participation): array => ['participation' => $participation, 'holder' => TransferParticipationLicence::holder($participation)])
            ->reject(fn (array $item): bool => in_array(self::identityKeyOf($item['participation']), $renewedHolders, true))
            ->unique(fn (array $item): string => self::identityKeyOf($item['participation']))
            ->map(fn (array $item): array => [
                'value' => 'renew:'.SubmitEnrollment::RENEW_FROM_RACE.$item['participation']->uuid,
                'label' => __('Renew for :year', ['year' => $year]).' · '.self::nameOf($item['participation']).' · '.$item['participation']->driver['licence_number'],
                'kind' => 'renewal',
                'group' => 'renewal',
                'name' => self::nameOf($item['participation']),
                'detail' => collect([
                    (string) __('Licence :number', ['number' => $item['participation']->driver['licence_number']]),
                    (string) __('raced :championship', ['championship' => $item['participation']->championship->title]),
                    (string) __('renews for :year', ['year' => $year]),
                ])->join(' · '),
                'category' => $item['participation']->licence_type?->value,
                'underage' => $item['holder'] !== null && $championship->requiresCompetitorFor($item['holder']),
                'parentCompetitor' => true,
                'asksFirstLicence' => false,
                'isFirstLicence' => false,
                'heldBib' => KeepReservedRaceNumber::find($championship, KeepReservedRaceNumber::provenLicenceHash($item['participation']))?->bib,
            ]);

        return $subjects
            ->concat($renewals->toBase())
            ->concat($raceRenewals->values())
            ->push([
                'value' => 'renew:'.SubmitEnrollment::RENEW_NEW,
                'label' => __('Request or renew for :year', ['year' => $year]).' · '.__('A driver not listed here (you or someone else)'),
                'kind' => 'renewal',
                'group' => 'other',
                'name' => (string) __('A driver not listed here (you or someone else)'),
                'detail' => (string) __('You enter their details after enrolling, and their :year licence number if they had one.', ['year' => $year - 1]),
                'category' => null,
                'underage' => false,
                'parentCompetitor' => true,
                'asksFirstLicence' => true,
                'isFirstLicence' => false,
                'heldBib' => null,
            ])
            ->values();
    }

    /**
     * The driver's name as registered for the race.
     */
    private static function nameOf(Participant $participation): string
    {
        return mb_trim(($participation->driver['first_name'] ?? '').' '.($participation->driver['last_name'] ?? ''));
    }

    /**
     * What tells the race's driver apart from licence holders, as HolderData::identityKey() does.
     */
    private static function identityKeyOf(Participant $participation): string
    {
        $fiscalCode = $participation->driver['fiscal_code'] ?? null;

        return mb_strtolower(filled($fiscalCode) ? $fiscalCode : self::nameOf($participation).' '.($participation->driver['birth_date'] ?? ''));
    }
}
