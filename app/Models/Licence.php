<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\Enrollments\GrantEnrollmentEntitlements;
use App\Concerns\HasLicenceType;
use App\Data\HolderData;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRole;
use App\Enums\LicenceSource;
use App\Support\LicenceCatalogue;
use Carbon\CarbonImmutable;
use Database\Factories\LicenceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * A licence held by a person and managed by a User, emitted on the platform or declared by the User.
 *
 * @property string $ulid
 * @property ?int $user_id Null once the account is deleted
 * @property LicenceProvider $provider
 * @property string $licence_type
 * @property bool $includes_competitor
 * @property LicenceRole $role
 * @property ?DriverLicence $race_licence_category
 * @property string $number
 * @property string $number_hash
 * @property int $validity_year
 * @property HolderData $holder
 * @property LicenceSource $source
 * @property ?CarbonImmutable $verified_at
 * @property ?int $verified_by
 * @property ?string $temporary_licence_path
 * @property ?int $licence_request_id
 * @property-read ?User $user
 * @property-read ?LicenceRequest $licenceRequest
 */
class Licence extends Model
{
    /** @use HasFactory<LicenceFactory> */
    use HasFactory;

    use HasLicenceType;
    use HasUlids;

    protected $attributes = [
        'includes_competitor' => false,
    ];

    protected $hidden = [
        'id',
        'number',
        'number_hash',
        'holder',
    ];

    protected $fillable = [
        'user_id',
        'provider',
        'licence_type',
        'includes_competitor',
        'role',
        'race_licence_category',
        'number',
        'validity_year',
        'holder',
        'source',
        'verified_at',
        'verified_by',
        'temporary_licence_path',
        'licence_request_id',
    ];

    /**
     * The hash race registration stores for the same licence number, see participants.driver_licence.
     */
    public static function hashNumber(string $number): string
    {
        return hash('sha512', $number);
    }

    /**
     * The Licence with the given ULID, null when none is given.
     */
    public static function findByUlid(?string $ulid): ?self
    {
        return $ulid === null ? null : self::query()->where('ulid', $ulid)->sole();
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
     * The User managing the licence.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The request the licence was emitted from.
     *
     * @return BelongsTo<LicenceRequest, $this>
     */
    public function licenceRequest(): BelongsTo
    {
        return $this->belongsTo(LicenceRequest::class);
    }

    /**
     * Whether the organizer can rely on the licence: emitted on the platform, or declared and verified.
     */
    public function isVerifiedOrEmitted(): bool
    {
        return $this->source === LicenceSource::Emitted || $this->isVerified();
    }

    /**
     * The organizer verified the declared licence. Entitlements claimed by its number move to it.
     */
    public function markVerifiedBy(User $organizer): void
    {
        DB::transaction(function () use ($organizer): void {
            $this->update([
                'verified_at' => now(),
                'verified_by' => $organizer->getKey(),
            ]);

            Entitlement::linkTo($this);
        });

        $grantEnrollmentEntitlements = app(GrantEnrollmentEntitlements::class);

        Enrollment::query()->where('licence_id', $this->getKey())->active()->get()
            ->each(fn (Enrollment $enrollment) => $grantEnrollmentEntitlements($enrollment));
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * Whether it is a declared licence the organizer has not verified yet. Only then the managing User can change or remove it.
     */
    public function isAwaitingVerification(): bool
    {
        return $this->source === LicenceSource::Declared && ! $this->isVerified();
    }

    /**
     * Whether an active Enrollment names the Licence, as its driver or Competitor.
     */
    public function isEnrolled(): bool
    {
        return Enrollment::query()
            ->active()
            ->where(fn (Builder $query) => $query->where('licence_id', $this->getKey())->orWhere('competitor_licence_id', $this->getKey()))
            ->exists();
    }

    /**
     * A link to download the temporary licence, valid for 15 minutes. Null when no temporary licence is attached.
     */
    public function temporaryLicenceUrl(): ?string
    {
        if ($this->temporary_licence_path === null) {
            return null;
        }

        return URL::temporarySignedRoute('my-licences.temporary-licence', now()->addMinutes(15), ['licence' => $this]);
    }

    /**
     * Only the declared licences the organizer has not verified yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingVerification(Builder $query): void
    {
        $query->where('source', LicenceSource::Declared)->whereNull('verified_at');
    }

    /**
     * Only the driver licences that can be enrolled in the championship: valid in its year, of a type the instance
     * handles, from any provider.
     *
     * @param  Builder<self>  $query
     */
    public function scopeEnrollableIn(Builder $query, Championship $championship): void
    {
        $query->where('role', LicenceRole::Driver)
            ->where('validity_year', $championship->start_at->year)
            ->ofEnabledType();
    }

    /**
     * Only the driver licences of an earlier year than the championship, of a type the instance handles, that can be
     * renewed for it.
     *
     * @param  Builder<self>  $query
     */
    public function scopeRenewableFor(Builder $query, Championship $championship): void
    {
        $query->where('role', LicenceRole::Driver)
            ->where('validity_year', '<', $championship->start_at->year)
            ->ofEnabledType();
    }

    /**
     * Only the licences that can name the Competitor in the championship: including a competitor licence, valid in its
     * year, of a type the instance handles.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCompetitorIn(Builder $query, Championship $championship): void
    {
        $query->where('includes_competitor', true)
            ->where('validity_year', $championship->start_at->year)
            ->ofEnabledType();
    }

    /**
     * Only the licences of a Licence Type the instance handles (LICENCE_TYPES), retired types included.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOfEnabledType(Builder $query): void
    {
        if (! LicenceCatalogue::restrictsTypes()) {
            return;
        }

        $query->where(function (Builder $query): void {
            foreach (LicenceProvider::cases() as $provider) {
                $query->orWhere(fn (Builder $query) => $query
                    ->where('provider', $provider)
                    ->whereIn('licence_type', LicenceCatalogue::types($provider, withInactive: true)->pluck('code')->all()));
            }
        });
    }

    /**
     * Only the licences managed by the given User.
     *
     * @param  Builder<self>  $query
     */
    public function scopeManagedBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->getKey());
    }

    protected static function booted(): void
    {
        static::saving(function (Licence $licence): void {
            if ($licence->isDirty('number')) {
                $licence->number_hash = self::hashNumber($licence->number);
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
            'provider' => LicenceProvider::class,
            'role' => LicenceRole::class,
            'includes_competitor' => 'boolean',
            'race_licence_category' => DriverLicence::class,
            'number' => 'encrypted',
            'validity_year' => 'integer',
            'holder' => HolderData::class.':encrypted',
            'source' => LicenceSource::class,
            'verified_at' => 'datetime',
        ];
    }
}
