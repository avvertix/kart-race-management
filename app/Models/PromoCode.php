<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EntitlementMode;
use App\Enums\PromoCodeStatus;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Database\Factories\PromoCodeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * A code that gives Entitlements to race fees in one championship once claimed, see
 * docs/reference/lifecycles.md#promo-code.
 *
 * @property string $ulid
 * @property string $code
 * @property int $championship_id
 * @property EntitlementMode $mode
 * @property int $amount
 * @property ?string $notes Why the code was issued, seen only by organizers
 * @property ?int $championship_award_id The award the code is a prize of
 * @property ?int $award_position The position in the award's ranking the code rewards, from 1
 * @property PromoCodeStatus $status
 * @property ?CarbonImmutable $claimed_at
 * @property ?int $claimed_by_user_id
 * @property ?int $licence_id
 * @property ?string $licence_hash
 * @property int $created_by
 * @property-read Championship $championship
 * @property-read User $createdBy
 * @property-read ?User $claimedBy
 * @property-read ?Licence $licence
 * @property-read ?Enrollment $creditedEnrollment
 * @property-read ?ChampionshipAward $award
 * @property-read ?Entitlement $entitlement
 */
class PromoCode extends Model
{
    /** @use HasFactory<PromoCodeFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * The characters of random codes: no 0/O nor 1/I, which are easily confused.
     */
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const RANDOM_LENGTH = 8;

    protected $fillable = [
        'code',
        'championship_id',
        'mode',
        'amount',
        'notes',
        'championship_award_id',
        'award_position',
        'status',
        'claimed_at',
        'claimed_by_user_id',
        'licence_id',
        'licence_hash',
        'created_by',
    ];

    /**
     * The code as stored: trimmed and uppercase, so codes are case-insensitive.
     */
    public static function normalize(string $code): string
    {
        return mb_strtoupper(mb_trim($code));
    }

    /**
     * A random code of RANDOM_LENGTH characters from ALPHABET.
     */
    public static function randomCode(): string
    {
        $alphabet = self::ALPHABET;

        return collect(range(1, self::RANDOM_LENGTH))
            ->map(fn (): string => $alphabet[random_int(0, mb_strlen($alphabet) - 1)])
            ->join('');
    }

    /**
     * The code typed by someone, ignoring case and surrounding spaces.
     */
    public static function findByCode(string $code): ?self
    {
        return self::query()->where('code', self::normalize($code))->first();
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
     * Get the route key for the model: the ULID makes the public page unguessable.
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
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The User who claimed the code, when claimed from an account.
     *
     * @return BelongsTo<User, $this>
     */
    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by_user_id');
    }

    /**
     * The Licence the code was claimed for, or that a licence number claim moved to.
     *
     * @return BelongsTo<Licence, $this>
     */
    public function licence(): BelongsTo
    {
        return $this->belongsTo(Licence::class);
    }

    /**
     * The award, usually of a past championship, the code is a prize of.
     *
     * @return BelongsTo<ChampionshipAward, $this>
     */
    public function award(): BelongsTo
    {
        return $this->belongsTo(ChampionshipAward::class, 'championship_award_id');
    }

    /**
     * The withdrawn or rejected Enrollment whose payment the code was issued for, see CreditEnrollmentPayment.
     *
     * @return HasOne<Enrollment, $this>
     */
    public function creditedEnrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class, 'credit_promo_code_id');
    }

    /**
     * The Entitlement the code became once claimed.
     *
     * @return MorphOne<Entitlement, $this>
     */
    public function entitlement(): MorphOne
    {
        return $this->morphOne(Entitlement::class, 'source');
    }

    /**
     * The codes whose code or notes contain the search, e.g. a driver's name or an award. A blank search keeps them all.
     *
     * @param  Builder<PromoCode>  $query
     */
    public function scopeMatching(Builder $query, ?string $search): void
    {
        if (blank($search)) {
            return;
        }

        $pattern = '%'.addcslashes($search, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->where('code', 'LIKE', $pattern)
            ->orWhere('notes', 'LIKE', $pattern));
    }

    /**
     * The QR code of the code's public page, as an SVG to embed in a page.
     */
    public function qrCodeSvg(): string
    {
        $svg = $this->qrCodeSvgFile(192, margin: 0);

        return mb_trim(mb_substr($svg, mb_strpos($svg, "\n") + 1));
    }

    /**
     * The QR code of the code's public page, as an SVG file to download. The margin is in modules: 4 is the quiet zone
     * scanners expect around a printed code.
     */
    public function qrCodeSvgFile(int $size = 1024, int $margin = 4): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle($size, $margin, null, null, self::qrCodeFill()), new SvgImageBackEnd)))
            ->writeString(route('public.promo-codes.show', $this));
    }

    /**
     * The QR code of the code's public page, as a PNG file to download, with the quiet zone around it.
     */
    public function qrCodePng(int $size = 1024): string
    {
        return (new Writer(new GDLibRenderer($size, 4, 'png', 9, self::qrCodeFill())))
            ->writeString(route('public.promo-codes.show', $this));
    }

    /**
     * What the code gives, e.g. "2 race fees".
     */
    public function benefit(): string
    {
        return $this->mode->describe($this->amount);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => EntitlementMode::class,
            'status' => PromoCodeStatus::class,
            'amount' => 'integer',
            'award_position' => 'integer',
            'claimed_at' => 'datetime',
        ];
    }

    /**
     * Dark modules on a white background.
     */
    private static function qrCodeFill(): Fill
    {
        return Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(45, 55, 72));
    }
}
