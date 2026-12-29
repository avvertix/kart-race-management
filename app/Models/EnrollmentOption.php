<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\LicenceTypeData;
use App\Enums\EntitlementMode;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRole;
use App\Support\LicenceCatalogue;
use Carbon\CarbonImmutable;
use Database\Factories\EnrollmentOptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * What a driver enrolls in a championship with: free or a fixed amount, possibly with a deposit first and the balance
 * due by a date, optionally covering the licence, reserving a race number and granting race fee discounts, and
 * possibly only for some licence categories.
 *
 * @property string $ulid
 * @property int $championship_id
 * @property string $title
 * @property ?string $description
 * @property bool $active
 * @property int $sort
 * @property int $amount
 * @property Currency $currency
 * @property ?int $deposit_amount
 * @property ?CarbonImmutable $balance_due_on
 * @property bool $covers_licence_renewal
 * @property bool $reserves_race_number
 * @property ?EntitlementMode $entitlement_mode
 * @property ?int $entitlement_amount
 * @property ?array<int, int> $licence_categories
 * @property-read Championship $championship
 */
class EnrollmentOption extends Model
{
    /** @use HasFactory<EnrollmentOptionFactory> */
    use HasFactory;

    use HasUlids;

    protected $attributes = [
        'active' => true,
        'sort' => 0,
        'amount' => 0,
        'currency' => 'EUR',
        'covers_licence_renewal' => false,
        'reserves_race_number' => false,
    ];

    protected $fillable = [
        'title',
        'description',
        'active',
        'sort',
        'amount',
        'currency',
        'deposit_amount',
        'balance_due_on',
        'covers_licence_renewal',
        'reserves_race_number',
        'entitlement_mode',
        'entitlement_amount',
        'licence_categories',
    ];

    /**
     * The payment terms of a deposit and a balance due date, null without a deposit. Shared with the Enrollment, which
     * keeps its own copy of the terms.
     */
    public static function describePaymentTerms(Currency $currency, ?int $depositAmount, ?CarbonImmutable $balanceDueOn): ?string
    {
        if ($depositAmount === null || $balanceDueOn === null) {
            return null;
        }

        return (string) __('Deposit :deposit, balance by :date', [
            'deposit' => $currency->format($depositAmount),
            'date' => $balanceDueOn->isoFormat('D MMMM YYYY'),
        ]);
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
     * @return BelongsTo<Championship, $this>
     */
    public function championship(): BelongsTo
    {
        return $this->belongsTo(Championship::class);
    }

    /**
     * Whether enrolling with the option is free.
     */
    public function isFree(): bool
    {
        return $this->amount === 0;
    }

    /**
     * Whether the option is offered to a licence of the category; any category when the option names none. A licence
     * of unknown category (a request whose type isn't chosen yet, or the renewal of a licence not on the platform) is
     * offered every option, and the organizer can move the Enrollment to the right one before confirming its payment.
     */
    public function isFor(?DriverLicence $category): bool
    {
        $categories = $this->licence_categories ?? [];

        return $category === null || $categories === [] || in_array($category->value, $categories, true);
    }

    /**
     * Whether a first licence costs the same as any other with this option, so it can be paid straight away: only one
     * driver Licence Type is possible, among those the instance handles and the championship and the option accept, and
     * its price is a single amount, as the option covers the licence or the instance has one renewal price.
     */
    public function hasCertainLicencePrice(): bool
    {
        $accepted = $this->championship->licences->accepted_driver_licences;

        $possibleTypes = collect(LicenceCatalogue::providers())
            ->flatMap(fn (LicenceProvider $provider): Collection => LicenceCatalogue::types($provider))
            ->filter(fn (LicenceTypeData $type): bool => $type->role === LicenceRole::Driver
                && $this->isFor($type->raceLicenceCategory)
                && ($accepted === [] || in_array($type->raceLicenceCategory?->value, $accepted, true)));

        return $possibleTypes->count() === 1
            && ($this->covers_licence_renewal || LicenceCatalogue::fixedRenewalPrice() !== null);
    }

    /**
     * The licence categories the option is limited to, empty for any.
     *
     * @return array<int, DriverLicence>
     */
    public function licenceCategories(): array
    {
        return array_values(array_filter(array_map(fn (int $value) => DriverLicence::tryFrom($value), $this->licence_categories ?? [])));
    }

    /**
     * The amount as shown to drivers, "Free" when nothing is due.
     */
    public function amountLabel(): string
    {
        return $this->isFree() ? (string) __('Free') : $this->currency->format($this->amount);
    }

    /**
     * How the amount is paid when it asks for a deposit first, e.g. "Deposit €300.00, balance by 31 March 2027"; null
     * when it is paid at once.
     */
    public function paymentTermsLabel(): ?string
    {
        return self::describePaymentTerms($this->currency, $this->deposit_amount, $this->balance_due_on);
    }

    /**
     * What the option includes and how it is paid, one short line each, as shown to drivers choosing it.
     *
     * @return list<string>
     */
    public function termsForDrivers(): array
    {
        $amount = (int) $this->entitlement_amount;

        return array_values(array_filter([
            $this->paymentTermsLabel(),
            $this->covers_licence_renewal ? (string) __('Covers the licence') : null,
            $this->reserves_race_number ? (string) __('Reserves a race number') : null,
            match ($this->entitlement_mode) {
                EntitlementMode::Credit => trans_choice('Includes :count race entry|Includes :count race entries', $amount, ['count' => $amount]),
                EntitlementMode::Balance => (string) __('Includes :amount of race fees', ['amount' => $this->currency->format($amount)]),
                null => null,
            },
            $this->licenceCategories() === [] ? null : collect($this->licenceCategories())->map->localizedName()->join(', '),
        ]));
    }

    /**
     * From when a driver can use the race fee discount of the option, null without one: it is granted with the licence,
     * see GrantEnrollmentEntitlements, and applied to the races registered for afterwards.
     */
    public function raceFeeDiscountNote(): ?string
    {
        if ($this->entitlement_mode === null) {
            return null;
        }

        return $this->isFree()
            ? (string) __('The included race fees apply to races you register for once the licence is issued and checked.')
            : (string) __('The included race fees apply to races you register for once the licence is issued and checked, and the payment confirmed.');
    }

    /**
     * Only the options offered to drivers.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOffered(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * Only the options offered to a licence of the category, see isFor().
     *
     * @param  Builder<self>  $query
     */
    public function scopeOfferedFor(Builder $query, ?DriverLicence $category): void
    {
        $query->offered()->when($category, fn (Builder $query, DriverLicence $category) => $query->where(fn (Builder $query) => $query
            ->whereNull('licence_categories')
            ->orWhereJsonLength('licence_categories', 0)
            ->orWhereJsonContains('licence_categories', $category->value)));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'sort' => 'integer',
            'amount' => 'integer',
            'currency' => Currency::class,
            'deposit_amount' => 'integer',
            'balance_due_on' => 'date',
            'covers_licence_renewal' => 'boolean',
            'reserves_race_number' => 'boolean',
            'entitlement_mode' => EntitlementMode::class,
            'entitlement_amount' => 'integer',
            'licence_categories' => 'array',
        ];
    }
}
