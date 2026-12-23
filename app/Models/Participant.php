<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\AliasesData;
use App\Data\RegistrationCostData;
use App\Enums\ItalianRegion;
use App\Notifications\ConfirmParticipantRegistration;
use App\Notifications\UpdateParticipantRegistration;
use App\ParticipantStatus;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\Carbon;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property ?DriverLicence $licence_type
 * @property ?array<string, mixed> $driver
 * @property ?RegistrationCostData $cost
 */
class Participant extends Model implements HasLocalePreference
{
    use HasFactory;
    use HasUlids;
    use LogsActivity;
    use Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'status',
        'bib',
        'category',
        'category_id',
        'first_name',
        'last_name',
        'added_by',
        'claimed_by',
        'licence_id',
        'confirmed_at',
        'consents',
        'race_id',
        'championship_id',
        'driver_licence',
        'racer_hash',
        'licence_type',
        'competitor_licence',
        'driver',
        'competitor',
        'mechanic',
        'vehicles',
        'use_bonus',
        'locale',
        'registration_completed_at',
        'payment_channel',
        'payment_confirmed_at',
        'notes',
        'aliases',
        'region',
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
     * The relationships that should always be loaded.
     *
     * @var array
     */
    protected $with = [
        'racingCategory',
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
     * Get the championship
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Championship, $this>
     */
    public function championship(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Championship::class);
    }

    /**
     * Get the race
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Race, $this>
     */
    public function race(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Race::class);
    }

    /**
     * Category
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Category, $this>
     */
    public function racingCategory(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    /**
     * Get the signatures applied to the participation
     */
    public function signatures()
    {
        return $this->hasMany(Signature::class);
    }

    /**
     * Get the payment proofs linked to the participation
     */
    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get the federation authorizations linked to the participation
     *
     * @return HasMany<FederationAuthorization, $this>
     */
    public function federationAuthorizations(): HasMany
    {
        return $this->hasMany(FederationAuthorization::class);
    }

    /**
     * Get the tires assigned to the participant
     */
    public function tires()
    {
        return $this->hasMany(Tire::class);
    }

    /**
     * Get the transponders assigned to the participant
     */
    public function transponders()
    {
        return $this->hasMany(Transponder::class);
    }

    public function participationHistory()
    {
        return $this
            ->hasMany(self::class, 'driver_licence', 'driver_licence')
            ->orderBy('created_at');
    }

    public function bonuses()
    {
        return $this->belongsToMany(Bonus::class, 'participant_bonus')
            ->withPivot('amount')
            ->withTimestamps();
    }

    /**
     * The Entitlements that discounted the race fee, with the discount in the pivot `amount`.
     *
     * @return BelongsToMany<Entitlement, $this>
     */
    public function entitlements(): BelongsToMany
    {
        return $this->belongsToMany(Entitlement::class, 'participant_entitlement')
            ->withPivot('amount')
            ->withTimestamps();
    }

    public function reservations()
    {
        return $this->hasMany(BibReservation::class, 'bib', 'bib')->notReleased();
    }

    /**
     * Get the participant results for this participant.
     * Results are linked via participant_id when available.
     */
    public function results()
    {
        return $this->hasMany(ParticipantResult::class);
    }

    /**
     * Filter races available for registration
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSearch($query, $terms)
    {
        return $query->when($terms, function ($query, $search) {
            $query->where(function ($query) use ($search) {
                $query->where('bib', e($search))
                    ->orWhere('first_name', 'LIKE', e($search).'%')
                    ->orWhere('last_name', 'LIKE', e($search).'%')
                    ->orWhere('driver_licence', hash('sha512', $search))
                    ->orWhere('competitor_licence', hash('sha512', $search));
            });
        });
    }

    public function scopeLicenceHash($query, $licence)
    {
        return $query->where('driver_licence', $licence);
    }

    public function scopeEmailHash($query, string $emailHash)
    {
        return $query->where('driver_email_hash', $emailHash);
    }

    public function scopeLicence($query, $licence)
    {
        return $query->where('driver_licence', hash('sha512', $licence));
    }

    public function scopeConfirmed($query)
    {
        return $query->whereNotNull('confirmed_at');
    }

    public function qrCodeSvg()
    {
        $svg = (new Writer(
            new ImageRenderer(
                new RendererStyle(192, 0, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(45, 55, 72))),
                new SvgImageBackEnd
            )
        ))->writeString($this->qrCodeUrl());

        return mb_trim(mb_substr($svg, mb_strpos($svg, "\n") + 1));
    }

    public function tiresQrCodeSvg()
    {
        $svg = (new Writer(
            new ImageRenderer(
                new RendererStyle(192, 0, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(45, 55, 72))),
                new SvgImageBackEnd
            )
        ))->writeString($this->tiresQrCodeUrl());

        return mb_trim(mb_substr($svg, mb_strpos($svg, "\n") + 1));
    }

    public function signedUrlParameters(): array
    {
        return ['registration' => $this, 'p' => $this->signatureContent()];
    }

    public function qrCodeUrl(): string
    {
        return URL::signedRoute(
            'registration.show',
            $this->signedUrlParameters()
        );
    }

    public function tiresQrCodeUrl(): string
    {
        return URL::signedRoute(
            'tires-verification.show',
            ['registration' => $this, 'p' => md5((string) $this->uuid)]
        );
    }

    public function signatureContent(): string
    {
        return "{$this->bib}-{$this->driver_licence}";
    }

    /**
     * Determine if the participant has signed the participation request.
     *
     * @return bool
     */
    public function hasSignedTheRequest()
    {
        return $this->signatures()->count() > 0;
    }

    /**
     * Send the participant verification notification.
     *
     * @return void
     */
    public function sendConfirmParticipantNotification()
    {
        $this->notify(new ConfirmParticipantRegistration);

        if ($this->competitor['email'] ?? false) {
            if ($this->competitor['email'] !== $this->driver['email']) {
                $this->notify(new ConfirmParticipantRegistration('competitor'));
            }
        }
    }

    /**
     * Send the participant update notification.
     *
     * @return void
     */
    public function sendUpdateParticipantNotification()
    {
        $notification = new UpdateParticipantRegistration;
        $this->notify($notification);

        if ($this->competitor['email'] ?? false) {
            if ($this->competitor['email'] !== $this->driver['email']) {
                $this->notify($notification);
            }
        }
    }

    /**
     * Route notifications for the mail channel.
     *
     * @param  \Illuminate\Notifications\Notification  $notification
     * @return array|string
     */
    public function routeNotificationForMail($notification)
    {
        // returning multiple values result in a single notification with more recipients
        // since we want a specific notification to verify the email addresses
        // we need to enqueue it twice and have identifiable recipients

        if ($notification instanceof ConfirmParticipantRegistration && $notification->target === 'competitor' && $this->competitor) {
            return [
                // $this->driver['email'] => "{$this->first_name} {$this->last_name}",
                $this->competitor['email'] => "{$this->competitor['first_name']} {$this->competitor['last_name']}",
            ];
        }

        return [
            $this->driver['email'] => "{$this->first_name} {$this->last_name}",
        ];
    }

    /**
     * Get the email to verify according to the target of the notification
     */
    public function getEmailForVerification($target = 'driver')
    {
        return $target === 'competitor' && $this->competitor ? $this->competitor['email'] : $this->driver['email'];
    }

    /**
     * Get the verification URL for the given notification target.
     *
     * @param  string  $target
     * @return string
     */
    public function verificationUrl($target = 'driver')
    {
        return URL::temporarySignedRoute(
            'participant.sign.create',
            Carbon::now()->addMinutes(Config::get('participant.verification.expire', 12 * Carbon::MINUTES_PER_HOUR)),
            [
                'p' => (string) $this->uuid,
                't' => $target,
                'hash' => sha1($this->getEmailForVerification($target)),
            ]
        );
    }

    /**
     * Confirm the payment of what the registration costs now. A cost changed afterwards leaves a difference to collect or
     * to refund, see paymentDifference().
     */
    public function confirmPayment(): void
    {
        $this->forceFill([
            'payment_confirmed_at' => now(),
            'payment_confirmed_amount' => $this->price()->last(),
        ])->save();
    }

    public function cancelPaymentConfirmation(): void
    {
        $this->forceFill([
            'payment_confirmed_at' => null,
            'payment_confirmed_amount' => null,
        ])->save();
    }

    /**
     * What the confirmed payment covered, in cents, or 0 when no payment is confirmed. A payment confirmed before the
     * amount was recorded is taken as covering the current cost.
     */
    public function paidAmount(): int
    {
        if ($this->payment_confirmed_at === null) {
            return 0;
        }

        return $this->payment_confirmed_amount ?? $this->price()->last();
    }

    /**
     * What is left to settle after the confirmed payment, in cents: positive to collect, negative to refund. It is 0
     * when the payment covers the cost, or when no payment is confirmed.
     */
    public function paymentDifference(): int
    {
        if ($this->payment_confirmed_at === null) {
            return 0;
        }

        return $this->price()->last() - $this->paidAmount();
    }

    /**
     * Get the price details for the participant.
     */
    public function price(): Collection
    {
        // Use cost field if available, otherwise calculate the cost

        if (filled($this->cost)) {
            return $this->cost->details();
        }

        return $this->calculateParticipationCost()->details();
    }

    /**
     * The Race Fee, in cents, the participant pays: the one saved with their cost, otherwise the one in force now.
     */
    public function raceFee(): int
    {
        return $this->cost->registration_cost ?? $this->race->feeFor($this->racingCategory);
    }

    /**
     * Calculate the cost. The fee and tires saved with the cost are kept, even if their prices changed since, unless
     * $currentPrices asks for the ones in force now. The discount is always worked out again.
     */
    public function calculateParticipationCost(bool $currentPrices = false): RegistrationCostData
    {
        if ($this->cost !== null && ! $currentPrices) {
            return new RegistrationCostData(
                registration_cost: $this->cost->registration_cost,
                tire_cost: $this->cost->tire_cost,
                tire_model: $this->cost->tire_model,
                discount: $this->discountFor($this->cost->registration_cost),
            );
        }

        $raceFee = $this->race->feeFor($this->racingCategory);

        $tire = $this->racingCategory?->tire;

        return new RegistrationCostData(
            registration_cost: $raceFee,
            tire_cost: $tire?->price,
            tire_model: $tire?->name,
            discount: $this->discountFor($raceFee),
        );
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'bib',
                'category',
                'category_id',
                'first_name',
                'last_name',
                'added_by',
                'confirmed_at',
                'driver_licence',
                'licence_type',
                'competitor_licence',
                'vehicles',
                'use_bonus',
                'driver->email',
                'competitor->email',
                'cost',
            ])
            ->dontLogIfAttributesChangedOnly(['updated_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Get the participant's preferred locale.
     *
     * @return string
     */
    public function preferredLocale()
    {
        return $this->locale ?? config('app.locale');
    }

    public function markOutOfZone($outOfZone = true)
    {
        $this->properties['out_of_zone'] = $outOfZone;
        $this->save();
    }

    public function wasProcessedForOutOfZone()
    {
        if (is_null($this->properties['out_of_zone'] ?? null)) {
            return false;
        }

        return true;
    }

    public function isOutOfZone()
    {
        if (is_null($this->properties['out_of_zone'] ?? null)) {
            return false;
        }

        return $this->properties['out_of_zone'] === true;
    }

    public function outOfZoneStatus()
    {
        if (! $this->wasProcessedForOutOfZone()) {
            return __('Out of zone not yet evaluated');
        }

        return $this->properties['out_of_zone'] ? __('Out of zone') : __('Within zone');
    }

    public function scopeRegistered(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('status', '!=', ParticipantStatus::Draft->value);
    }

    public function isDraft(): bool
    {
        return $this->status === ParticipantStatus::Draft;
    }

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::saving(function (Participant $participant) {
            if ($participant->driver_licence && blank($participant->racer_hash)) {
                $participant->racer_hash = mb_substr($participant->driver_licence, 0, 8);
            }
        });
    }

    protected function engine(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: function ($value = null) {
            return $this->vehicles[0]['engine_manufacturer'] ?? null;
        });
    }

    protected function email(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: function ($value = null) {
            return $this->driver['email'] ?? null;
        });
    }

    protected function competitorEmail(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: function ($value = null) {
            return $this->competitor['email'] ?? null;
        });
    }

    protected function fullName(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: function ($value = null) {
            return str()->title($this->first_name.' '.$this->last_name);
        });
    }

    protected function regionAndNationality(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: function ($value = null) {

            if (blank($this->region)) {
                return $this->driver['nationality'];
            }

            return str()->title($this->driver['nationality'].' '.$this->region->label());
        });
    }

    protected function driverFiscalCode(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: function ($value = null) {
            return $this->driver['fiscal_code'] ?? null;
        });
    }

    protected function driverLicenceNumber(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: function ($value = null) {
            return $this->driver['licence_number'] ?? null;
        });
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'status' => ParticipantStatus::class,
            'licence_type' => DriverLicence::class,
            'driver' => 'encrypted:json',
            'competitor' => 'encrypted:json',
            'mechanic' => 'encrypted:json',
            'vehicles' => AsCollection::class,
            'confirmed_at' => 'datetime',
            'registration_completed_at' => 'datetime',
            'payment_confirmed_at' => 'datetime',
            'payment_confirmed_amount' => 'integer',
            'consents' => AsArrayObject::class,
            'use_bonus' => 'boolean',
            'properties' => AsArrayObject::class,
            'wildcard' => 'boolean',
            'payment_channel' => PaymentChannelType::class,
            'aliases' => AliasesData::class,
            'cost' => RegistrationCostData::class,
            'region' => ItalianRegion::class,
        ];
    }

    /**
     * The discount from bonuses and Entitlements, as a negative amount. It never exceeds the race fee, so it never pays for
     * the tires.
     */
    private function discountFor(int $raceFee): int
    {
        $bonusMode = $this->championship->bonuses->bonus_mode ?? BonusMode::CREDIT;

        $fixedBonusAmount = $this->championship->bonuses->fixed_bonus_amount ?? (int) config('races.bonus_amount');

        // Sum the actual deducted amounts from the pivot table
        $totalDiscount = 0;

        if ($this->use_bonus) {
            $totalDiscount = $bonusMode === BonusMode::BALANCE ? $this->bonuses->sum('pivot.amount') : ($this->bonuses->count() * $fixedBonusAmount);
        }

        $totalDiscount += (int) $this->entitlements()->sum('participant_entitlement.amount');

        return 0 - min($totalDiscount, $raceFee);
    }
}
