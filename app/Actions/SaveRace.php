<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\ItalianRegion;
use App\Models\Championship;
use App\Models\Race;
use App\Models\RaceType;
use App\Models\RegistrationForm;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;

/**
 * Create a race in a championship, or update an existing one, from the race form or an imported line.
 *
 * Dates are read in the races timezone. A date without a time starts and ends at the configured race times.
 *
 * @phpstan-type RaceInput array{start?: string, end?: ?string, title?: string, description?: ?string, track?: string, hidden?: ?string, participants_total_limit?: int|string|null, race_type?: int|string|null, registration_opens_at?: ?string, registration_closes_at?: ?string, registration_form?: ?string, bonus_enabled?: ?string, entitlements_enabled?: ?string, zone_regions?: ?array<int, string>, registration_price?: int|string|null}
 */
class SaveRace
{
    /**
     * @param  RaceInput  $input
     *
     * @throws ValidationException
     */
    public function create(Championship $championship, array $input): Race
    {
        return $this->save($championship->races()->make(), $championship, $input);
    }

    /**
     * @param  RaceInput  $input
     *
     * @throws ValidationException
     */
    public function update(Race $race, array $input): Race
    {
        return $this->save($race, $race->championship()->sole(), $input);
    }

    /**
     * @param  RaceInput  $input
     */
    private function save(Race $race, Championship $championship, array $input): Race
    {
        $validated = Validator::make($input, $this->rules($race, $championship, $input))->validate();

        $start = $this->parseDate($validated['start'], config('races.start_time'));
        $end = filled($validated['end'] ?? null)
            ? $this->parseDate($validated['end'], config('races.end_time'))
            : $start->setTimeFromTimeString(config('races.end_time'));

        $registrationOpensAt = filled($validated['registration_opens_at'] ?? null)
            ? Date::parse($validated['registration_opens_at'], config('races.timezone'))
            : $start->subHours((int) config('races.registration.opens'));
        $registrationClosesAt = filled($validated['registration_closes_at'] ?? null)
            ? Date::parse($validated['registration_closes_at'], config('races.timezone'))
            : $start->subHours((int) config('races.registration.closes'));

        $race->fill([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'track' => $validated['track'],
            'event_start_at' => $start->setTimezone(config('app.timezone')),
            'event_end_at' => $end->setTimezone(config('app.timezone')),
            'registration_opens_at' => $registrationOpensAt->setTimezone(config('app.timezone')),
            'registration_closes_at' => $registrationClosesAt->setTimezone(config('app.timezone')),
            'hide' => ($validated['hidden'] ?? null) === 'true',
            'participant_limits' => filled($validated['participants_total_limit'] ?? null)
                ? ($race->participant_limits ?? collect())->merge(['total' => (int) $validated['participants_total_limit']])
                : null,
            'type' => filled($validated['race_type'] ?? null) ? RaceType::from((int) $validated['race_type']) : RaceType::LOCAL,
            'registration_form' => filled($validated['registration_form'] ?? null) ? RegistrationForm::from($validated['registration_form']) : null,
            'bonus_enabled' => ($validated['bonus_enabled'] ?? null) === 'false' ? false : null,
            'entitlements_enabled' => ($validated['entitlements_enabled'] ?? null) === 'false' ? false : null,
            'zone_regions' => filled($validated['zone_regions'] ?? null) ? $validated['zone_regions'] : null,
            'registration_price' => filled($validated['registration_price'] ?? null) ? (int) $validated['registration_price'] : null,
        ])->save();

        return $race;
    }

    /**
     * A race starts today or later. An existing race keeps its start date, also once it has passed.
     *
     * Bonuses and promo codes are switched on by the championship: a race can only opt out of the one the championship uses.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function rules(Race $race, Championship $championship, array $input): array
    {
        $keepsItsStartDate = $race->exists
            && ($input['start'] ?? null) === Date::parse($race->event_start_at)->setTimezone(config('races.timezone'))->toDateString();

        return [
            'start' => array_filter([
                'required',
                'date',
                $keepsItsStartDate ? null : 'after_or_equal:'.Date::today(config('races.timezone'))->toDateString(),
            ]),
            'end' => ['nullable', 'date', 'after_or_equal:start'],
            'title' => ['required', 'string', 'max:250', Rule::unique(Race::class, 'title')->where('championship_id', $race->championship_id)->ignore($race)],
            'description' => ['nullable', 'string', 'max:1000'],
            'track' => ['required', 'string', 'max:250'],
            'hidden' => ['nullable', 'in:true,false'],
            'participants_total_limit' => ['nullable', 'integer', 'min:1'],
            'race_type' => ['nullable', 'integer', new Enum(RaceType::class)],
            'registration_opens_at' => ['nullable', 'date', 'before:start'],
            'registration_closes_at' => ['nullable', 'date', 'after:registration_opens_at'],
            'registration_form' => ['nullable', new Enum(RegistrationForm::class)],
            'bonus_enabled' => ['nullable', Rule::prohibitedIf(! $championship->isBonusEnabled()), 'in:false'],
            'entitlements_enabled' => ['nullable', Rule::prohibitedIf(! $championship->entitlements_enabled), 'in:false'],
            'zone_regions' => ['nullable', 'array'],
            'zone_regions.*' => ['string', new Enum(ItalianRegion::class)],
            'registration_price' => ['nullable', 'integer', 'min:0'],
        ];
    }

    private function parseDate(string $value, string $defaultTime): CarbonImmutable
    {
        $date = CarbonImmutable::parse($value, config('races.timezone'));

        return Str::contains($value, ':') ? $date : $date->setTimeFromTimeString($defaultTime);
    }
}
