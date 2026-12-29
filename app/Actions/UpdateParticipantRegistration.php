<?php

declare(strict_types=1);

namespace App\Actions;

use App\Events\ParticipantUpdated;
use App\Listeners\ApplyBonusToParticipant;
use App\Listeners\ApplyEntitlementToParticipant;
use App\Listeners\CheckParticipantForWildcard;
use App\Listeners\RemoveBonusFromParticipantWhenCostChanges;
use App\Listeners\RemoveEntitlementFromParticipantWhenCostChanges;
use App\Models\Category;
use App\Models\CompetitorLicence;
use App\Models\DriverLicence;
use App\Models\Participant;
use App\Models\Race;
use App\Models\Sex;
use App\Models\User;
use App\Validation\ParticipantValidationRules;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Pipeline;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateParticipantRegistration
{
    use ParticipantValidationRules;

    /**
     * Validate and create a new race participant.
     */
    public function __invoke(Race $race, Participant $participant, array $input, ?User $user = null): Participant
    {
        $validatedInput = Validator::make($input, [
            ...$this->getBibValidationRules(),
            ...$this->getCategoryValidationRules((int) $race->championship_id),
            ...$this->getDriverValidationRules($race),
            ...$this->getCompetitorValidationRules($race),
            ...$this->getMechanicValidationRules($race),
            ...$this->getVehicleValidationRules($race),
        ])->validate();

        $category = Category::whereUlid($validatedInput['category'])->firstOrFail();

        $categoryChanged = $participant->category_id !== $category->getKey();

        $originalDriverEmail = $participant->driver['email'] ?? '';

        try {

            $licenceHash = hash('sha512', $validatedInput['driver_licence_number']);

            $licenceChanged = $participant->driver_licence !== $licenceHash;

            $hasSharedBib = $this->usesSharedBib($race, $validatedInput['driver_licence_number'], $validatedInput['bib']);

            $updatedParticipant = Cache::lock("participant:{$validatedInput['bib']}", 10)->block(5, function () use ($race, $validatedInput, $participant, $category, $categoryChanged, $licenceHash, $hasSharedBib, $user) {

                $bibRules = [];

                if (! $hasSharedBib) {
                    $bibRules = [
                        Rule::unique('participants', 'bib')->ignore($participant)->where(fn ($query) => $query->where('race_id', $participant->race->getKey())),
                        Rule::unique('participants', 'bib')
                            ->ignore($participant)
                            ->where(fn ($query) => $query
                                ->where('championship_id', $participant->race->championship_id)
                                ->where('driver_licence', '!=', $licenceHash)),
                    ];
                }

                $validatedBib = Validator::make($validatedInput, [
                    'bib' => $bibRules,
                ])
                    ->after(function ($validator) use ($participant, $validatedInput, $licenceHash, $hasSharedBib, $user): void {
                        if ($hasSharedBib) {
                            return;
                        }

                        $this->ensureBibNotReservedByOtherDriver($validator, $participant->race->championship_id, [
                            'driver_first_name' => $validatedInput['driver_first_name'],
                            'driver_last_name' => $validatedInput['driver_last_name'],
                            'bib' => $validatedInput['bib'],
                            'driver_licence_number' => $licenceHash,
                        ], [$user?->getKey(), $participant->added_by, $participant->claimed_by]);

                    })
                    ->validate();

                $licenceHash = hash('sha512', $validatedInput['driver_licence_number']);

                if ($categoryChanged) {
                    // A new category brings its own fee and tires: forget the saved ones, so the cost is worked out again
                    $participant->forceFill(['cost' => null]);
                }

                $participant->update([
                    'bib' => $validatedInput['bib'],
                    'category' => $validatedInput['category'],
                    'category_id' => $category->getKey(),
                    'first_name' => $validatedInput['driver_first_name'],
                    'last_name' => $validatedInput['driver_last_name'],
                    'driver_licence' => $licenceHash,
                    'racer_hash' => mb_substr($licenceHash, 0, 8),
                    'competitor_licence' => isset($validatedInput['competitor_licence_number']) ? hash('sha512', $validatedInput['competitor_licence_number']) : null,
                    'licence_type' => $validatedInput['driver_licence_type'] ?? DriverLicence::LOCAL_NATIONAL->value,
                    'driver' => [
                        'first_name' => $validatedInput['driver_first_name'],
                        'last_name' => $validatedInput['driver_last_name'],
                        'licence_type' => $validatedInput['driver_licence_type'] ?? DriverLicence::LOCAL_NATIONAL->value,
                        'licence_number' => $validatedInput['driver_licence_number'],
                        'fiscal_code' => $validatedInput['driver_fiscal_code'],
                        'licence_renewed_at' => $validatedInput['driver_licence_renewed_at'] ?? null,
                        'nationality' => $validatedInput['driver_nationality'],
                        'email' => str($validatedInput['driver_email'])->lower()->toString(),
                        'phone' => $validatedInput['driver_phone'],
                        'birth_date' => Date::normalizeToDateString($validatedInput['driver_birth_date']),
                        'birth_place' => $validatedInput['driver_birth_place'],
                        'medical_certificate_expiration_date' => Date::normalizeToDateString($validatedInput['driver_medical_certificate_expiration_date'] ?? null),
                        'residence_address' => $this->processAddressInput($validatedInput, 'driver_residence'),
                        'sex' => $validatedInput['driver_sex'] ?? Sex::UNSPECIFIED,
                    ],
                    'competitor' => isset($validatedInput['competitor_licence_number']) ? [
                        'first_name' => $validatedInput['competitor_first_name'],
                        'last_name' => $validatedInput['competitor_last_name'],
                        'licence_type' => $validatedInput['competitor_licence_type'] ?? CompetitorLicence::LOCAL->value,
                        'licence_number' => $validatedInput['competitor_licence_number'],
                        'fiscal_code' => $validatedInput['competitor_fiscal_code'],
                        'licence_renewed_at' => $validatedInput['competitor_licence_renewed_at'] ?? null,
                        'nationality' => $validatedInput['competitor_nationality'],
                        'email' => str($validatedInput['competitor_email'])->lower()->toString(),
                        'phone' => $validatedInput['competitor_phone'],
                        'birth_date' => Date::normalizeToDateString($validatedInput['competitor_birth_date'] ?? null),
                        'birth_place' => $validatedInput['competitor_birth_place'],
                        'residence_address' => $this->processAddressInput($validatedInput, 'competitor_residence'),
                    ] : null,
                    'mechanic' => isset($validatedInput['mechanic_name']) && isset($validatedInput['mechanic_licence_number']) ? [
                        'name' => $validatedInput['mechanic_name'],
                        'licence_number' => $validatedInput['mechanic_licence_number'],
                    ] : null,
                    'vehicles' => $this->processVehicle($validatedInput, $race),
                ]);

                return $participant->fresh();
            });

            Pipeline::send(new ParticipantUpdated($updatedParticipant, $race, $categoryChanged, $licenceChanged))
                ->through([
                    RemoveBonusFromParticipantWhenCostChanges::class,
                    RemoveEntitlementFromParticipantWhenCostChanges::class,
                    ApplyBonusToParticipant::class,
                    ApplyEntitlementToParticipant::class,
                    CalculateParticipationCost::class,
                    CheckParticipantForWildcard::class,
                ])
                ->thenReturn();

            if ($originalDriverEmail !== $updatedParticipant->driver['email']) {
                $updatedParticipant->sendConfirmParticipantNotification();
            }

            return $updatedParticipant;

        } catch (LockTimeoutException $th) {
            throw ValidationException::withMessages([
                'bib' => __('The race number has already been taken.'),
            ]);
        }
    }
}
