<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\BonusSettingsData;
use App\Data\EnrollmentSettingsData;
use App\Data\HolderData;
use App\Data\LicenceSettingsData;
use App\Data\PaymentSettingsData;
use App\Data\RegistrationSettingsData;
use App\Data\WildcardSettingsData;
use App\Enums\EnrollmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property LicenceSettingsData $licences
 * @property EnrollmentSettingsData $enrollment
 * @property WildcardSettingsData $wildcard
 * @property BonusSettingsData $bonuses
 * @property PaymentSettingsData $payment
 * @property CarbonImmutable $start_at
 * @property ?CarbonImmutable $end_at
 */
class Championship extends Model
{
    use HasFactory;
    use HasUlids;

    /**
     * How long after closing a championship still counts as previous to a new one: participants' data gets outdated.
     */
    private const PREVIOUS_CHAMPIONSHIP_MONTHS = 6;

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'start_at',
        'end_at',
        'title',
        'description',
        'registration_form',
        'bonus_enabled',
        'entitlements_enabled',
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
     * The championships open for enrollment now, latest first.
     *
     * @return Collection<int, self>
     */
    public static function openForEnrollment(int $limit = 5): Collection
    {
        return self::query()
            ->where('enrollment->enabled', true)
            ->orderByDesc('start_at')
            ->get()
            ->filter(fn (self $championship) => $championship->enrollment->isOpen())
            ->take($limit)
            ->values();
    }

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
     * The championships that started before this one and closed at most a few months before its start, or overlap
     * with it. Championships without an end date are excluded, as their age is unknown.
     *
     * @return Builder<self>
     */
    public function previousChampionships(): Builder
    {
        return self::query()
            ->where('start_at', '<', $this->start_at)
            ->where('end_at', '>=', $this->start_at->subMonths(self::PREVIOUS_CHAMPIONSHIP_MONTHS));
    }

    /**
     * Get the races within the championship.
     *
     * @return HasMany<Race, $this>
     */
    public function races(): HasMany
    {
        return $this->hasMany(Race::class)->orderBy('event_start_at');
    }

    /**
     * Get the categories that can participate.
     *
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * Get the allowed tire models.
     *
     * @return HasMany<ChampionshipTire, $this>
     */
    public function tires(): HasMany
    {
        return $this->hasMany(ChampionshipTire::class);
    }

    /**
     * Get the point schemes.
     *
     * @return HasMany<ChampionshipPointScheme, $this>
     */
    public function pointSchemes(): HasMany
    {
        return $this->hasMany(ChampionshipPointScheme::class);
    }

    /**
     * The options drivers enroll with, in the organizer's order.
     *
     * @return HasMany<EnrollmentOption, $this>
     */
    public function enrollmentOptions(): HasMany
    {
        return $this->hasMany(EnrollmentOption::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * Get the awards.
     *
     * @return HasMany<ChampionshipAward, $this>
     */
    public function awards(): HasMany
    {
        return $this->hasMany(ChampionshipAward::class);
    }

    /**
     * Whether the holder is underage when the championship starts.
     */
    public function isUnderageAtStart(HolderData $holder): bool
    {
        return CarbonImmutable::parse($holder->birth_date)->diffInYears($this->start_at) < LicenceRequest::ADULT_AGE;
    }

    /**
     * Whether enrolling the holder needs a Competitor Licence: underage when the championship starts, and the
     * championship asks for it.
     */
    public function requiresCompetitorFor(HolderData $holder): bool
    {
        return $this->enrollment->requires_competitor_when_underage && $this->isUnderageAtStart($holder);
    }

    /**
     * The promo codes issued for the championship.
     *
     * @return HasMany<PromoCode, $this>
     */
    public function promoCodes(): HasMany
    {
        return $this->hasMany(PromoCode::class);
    }

    /**
     * The Licences enrolled in the championship.
     *
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * Whether the organizer has Enrollments to list: enrollment is enabled, or was when drivers enrolled.
     */
    public function listsEnrollments(): bool
    {
        return $this->enrollment->enabled || $this->enrollments()->exists();
    }

    /**
     * How many Enrollments wait for the organizer to confirm or reject them.
     */
    public function enrollmentsToProcessCount(): int
    {
        return $this->enrollments()->where('status', EnrollmentStatus::Submitted)->count();
    }

    /**
     * Get the BIB reservations.
     *
     * @return HasMany<BibReservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(BibReservation::class)->orderBy('bib', 'asc');
    }

    /**
     * Get the bonus for drivers in this championship.
     *
     * @return HasMany<Bonus, $this>
     */
    public function bonuses(): HasMany
    {
        return $this->hasMany(Bonus::class);
    }

    /**
     * Whether bonuses reduce the race fees: unless turned off, and never alongside promo codes and enrollment discounts.
     */
    public function isBonusEnabled(): bool
    {
        return ! $this->entitlements_enabled && $this->bonus_enabled !== false;
    }

    /**
     * Get the saved penalty templates for this championship.
     *
     * @return HasMany<ChampionshipPenalty, $this>
     */
    public function penalties(): HasMany
    {
        return $this->hasMany(ChampionshipPenalty::class)->orderBy('title');
    }

    /**
     * The name of who issues the licences, as shown in licence descriptions and the race rules: the championship's
     * Licence Provider, or the platform-wide provider when none is chosen.
     */
    public function licenceProviderName(): string
    {
        return $this->licences->provider?->label() ?? config('races.licence.provider');
    }

    /**
     * The bank account the championship is paid to: each detail from its payment settings, or the organizer's when empty.
     */
    public function bankDetails(): PaymentSettingsData
    {
        return $this->payment->withOrganizerFallback();
    }

    protected function period(): Attribute
    {
        return Attribute::make(get: function () {
            return $this->start_at->toDateString().' — '.(optional($this->end_at)->toDateString() ?? '...');
        });
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'wildcard' => WildcardSettingsData::class.':default',
            'registration_price' => 'integer',
            'payment' => PaymentSettingsData::class.':default',
            'bonuses' => BonusSettingsData::class.':default',
            'licences' => LicenceSettingsData::class.':default',
            'enrollment' => EnrollmentSettingsData::class.':default',
            'registration_form' => RegistrationForm::class,
            'bonus_enabled' => 'boolean',
            'entitlements_enabled' => 'boolean',
            'registration_settings' => RegistrationSettingsData::class.':default',
        ];
    }
}
