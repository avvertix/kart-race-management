<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ItalianRegion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Race extends Model
{
    use HasFactory;
    use HasUlids;

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'event_start_at',
        'event_end_at',
        'registration_opens_at',
        'registration_closes_at',
        'track',
        'title',
        'description',
        'tags',
        'properties',
        'hide',
        'participant_limits',
        'type',
        'point_multiplier',
        'rain',
        'registration_form',
        'bonus_enabled',
        'entitlements_enabled',
        'zone_regions',
        'registration_price',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array
     */
    protected $hidden = [
        'id',
    ];

    /**
     * Get the columns that should receive a unique identifier.
     *
     * @return array
     */
    public function uniqueIds()
    {
        return ['uuid'];
    }

    /**
     * Get the route key for the model.
     *
     * @return string
     */
    public function getRouteKeyName()
    {
        return 'uuid';
    }

    /**
     * Get the championship that contains the race.
     *
     * @return BelongsTo<Championship, $this>
     */
    public function championship(): BelongsTo
    {
        return $this->belongsTo(Championship::class);
    }

    /**
     * Get the participants to the race.
     *
     * @return HasMany<Participant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class)->registered();
    }

    /**
     * Get the run results for the race.
     *
     * @return HasMany<RunResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(RunResult::class);
    }

    /**
     * Get the communications posted for this race.
     *
     * @return HasMany<RaceCommunication, $this>
     */
    public function communications(): HasMany
    {
        return $this->hasMany(RaceCommunication::class)->latest();
    }

    /**
     * Filter races available for registration
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeWithRegistrationOpen($query)
    {
        $now = now();

        return $query
            ->where('registration_opens_at', '<=', $now)
            ->where('registration_closes_at', '>=', $now);
    }

    /**
     * Filter races that happens today
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeNextRaces($query)
    {
        $now = now()->startOfDay();

        return $query
            // ->where('registration_opens_at', '<=', $now)
            // ->orWhere('registration_closes_at', '>=', $now)
            ->where('event_start_at', '>=', $now);
    }

    /**
     * Filter races that happens today
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeActive($query)
    {
        $now = now();

        return $query
            ->whereNull('canceled_at')
            ->where('registration_closes_at', '<=', $now)
            ->where('event_end_at', '>=', $now);
    }

    /**
     * Filter closed and completed races
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeClosed($query)
    {
        $now = now();

        return $query
            ->whereNull('canceled_at')
            ->where('event_end_at', '<', $now);
    }

    /**
     * Filter races that are scheduled or completed. Exclude canceled races.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeNotCanceled($query)
    {
        $now = now();

        return $query
            ->whereNull('canceled_at');
    }

    /**
     * Filter only visible races
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeVisible($query)
    {
        return $query
            ->where('hide', false);
    }

    /**
     * Filter races that are hidden
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeHidden($query)
    {
        return $query
            ->where('hide', true);
    }

    public function hasTotalParticipantLimit()
    {
        $limit = $this->getTotalParticipantLimit();

        return $limit !== null;
    }

    public function getTotalParticipantLimit()
    {
        return $this->participant_limits?->get('total');
    }

    public function hasZoneConfigured(): bool
    {
        return $this->zone_regions !== null && $this->zone_regions->isNotEmpty();
    }

    public function isProvinceInZone(string $province): bool
    {
        foreach ($this->zone_regions ?? [] as $regionValue) {
            $region = ItalianRegion::tryFrom($regionValue);
            if ($region?->containsProvince($province)) {
                return true;
            }
        }

        return false;
    }

    public function isLocal()
    {
        return $this->type === RaceType::LOCAL;
    }

    public function isNational()
    {
        return $this->type === RaceType::NATIONAL;
    }

    public function isNationalOrInternational()
    {
        return in_array($this->type, [RaceType::NATIONAL, RaceType::INTERNATIONAL], true);
    }

    public function isInternational()
    {
        return $this->type === RaceType::INTERNATIONAL;
    }

    public function isCancelled(): bool
    {
        return ! is_null($this->canceled_at);
    }

    /**
     * Whether legacy Bonuses apply to the race fees: never when the championship uses Entitlements instead, see
     * docs/adr/0003-entitlements-separate-from-bonuses.md.
     */
    public function isBonusEnabled(): bool
    {
        /** @var Championship|null $championship */
        $championship = $this->getRelationValue('championship');

        if ($championship !== null && $championship->entitlements_enabled) {
            return false;
        }

        if ($this->bonus_enabled !== null) {
            return $this->bonus_enabled;
        }

        $championshipBonusEnabled = $this->championship?->bonus_enabled;
        if ($championshipBonusEnabled !== null) {
            return $championshipBonusEnabled;
        }

        return true;
    }

    /**
     * Whether Entitlements from promo codes and enrollment options apply to the race fees: when the championship enables them,
     * unless the race opts out.
     */
    public function isEntitlementEnabled(): bool
    {
        /** @var Championship|null $championship */
        $championship = $this->getRelationValue('championship');

        return $championship !== null && $championship->entitlements_enabled && $this->entitlements_enabled !== false;
    }

    /**
     * The Race Fee, in cents, for who registers now in the category: the race's own, or the category's, or the
     * championship's, or the platform default, also for a registration without a category. See ADR 0007.
     */
    public function feeFor(?Category $category): int
    {
        return $this->registration_price
            ?? $category->registration_price
            ?? $this->championship->registration_price
            ?? (int) config('races.price');
    }

    /**
     * The event dates in the current locale and the race timezone.
     *
     * The locale is set through settings(), as Carbon types locale() as returning a string too.
     *
     * @return Attribute<string, never>
     */
    protected function period(): Attribute
    {
        return Attribute::make(get: function () {
            $locale = ['locale' => app()->currentLocale()];

            if ($this->event_end_at && ! $this->event_end_at->isSameDay($this->event_start_at)) {
                return $this->event_start_at->settings($locale)->setTimezone($this->timezone)->isoFormat('l').' — '.$this->event_end_at->settings($locale)->setTimezone($this->timezone)->isoFormat('l');
            }

            return $this->event_start_at->settings($locale)->setTimezone($this->timezone)->isoFormat('D MMM YYYY');
        });
    }

    /**
     * Is the registration open for the race?
     */
    protected function isRegistrationOpen(): Attribute
    {
        return Attribute::make(get: function () {
            $now = now();

            return
                $this->registration_opens_at->lessThanOrEqualTo($now) &&
                $this->registration_closes_at->greaterThanOrEqualTo($now);
        });
    }

    protected function status(): Attribute
    {
        return Attribute::make(get: function () {
            if (! is_null($this->canceled_at)) {
                return 'canceled';
            }
            $todayStartOfDay = today();
            $todayEndOfDay = today()->endOfDay();
            if ($this->event_start_at->betweenIncluded($todayStartOfDay, $todayEndOfDay)
               || $this->event_end_at->betweenIncluded($todayStartOfDay, $todayEndOfDay)) {
                return 'active';
            }
            if ($this->isRegistrationOpen) {
                return 'registration_open';
            }
            if ($todayStartOfDay->lessThan($this->event_start_at)) {
                return 'scheduled';
            }

            return 'concluded';
        });
    }

    /**
     * @return Attribute<string, never>
     */
    protected function timezone(): Attribute
    {
        return Attribute::make(get: function () {
            return config('races.timezone', 'UTC');
        });
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'event_start_at' => 'datetime',
            'event_end_at' => 'datetime',
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'canceled_at' => 'datetime',
            'tags' => AsCollection::class,
            'properties' => AsArrayObject::class,
            'hide' => 'boolean',
            'participant_limits' => AsCollection::class,
            'type' => RaceType::class,
            'point_multiplier' => 'float',
            'rain' => 'boolean',
            'registration_form' => RegistrationForm::class,
            'bonus_enabled' => 'boolean',
            'entitlements_enabled' => 'boolean',
            'zone_regions' => AsCollection::class,
            'registration_price' => 'integer',
        ];
    }
}
