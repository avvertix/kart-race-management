<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property AwardType $type
 * @property AwardRankingMode $ranking_mode
 * @property ?int $best_n
 * @property bool $best_n_is_minimum
 */
class ChampionshipAward extends Model
{
    use HasFactory;
    use HasUlids;

    protected $hidden = [
        'id',
    ];

    protected $fillable = [
        'championship_id',
        'name',
        'type',
        'ranking_mode',
        'best_n',
        'best_n_is_minimum',
        'wildcard_filter',
        'category_id',
        'published_at',
    ];

    /**
     * Get the columns that should receive a unique identifier.
     *
     * @return array
     */
    public function uniqueIds()
    {
        return ['ulid'];
    }

    /**
     * Get the route key for the model.
     *
     * @return string
     */
    public function getRouteKeyName()
    {
        return 'ulid';
    }

    /**
     * Get the championship.
     *
     * @return BelongsTo<Championship, $this>
     */
    public function championship(): BelongsTo
    {
        return $this->belongsTo(Championship::class);
    }

    /**
     * Get the category (for category awards).
     *
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the selected categories (for overall and day awards).
     *
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'championship_award_category');
    }

    /**
     * Get the selected races (for specific-races mode).
     *
     * @return BelongsToMany<Race, $this>
     */
    public function races(): BelongsToMany
    {
        return $this->belongsToMany(Race::class, 'championship_award_race');
    }

    public function isCategoryAward(): bool
    {
        return $this->type === AwardType::Category;
    }

    public function isOverallAward(): bool
    {
        return $this->type === AwardType::Overall;
    }

    /**
     * A day award ranks a group of categories within a single race, adding the
     * size of the sessions the driver raced in as a bonus to the points.
     */
    public function isDayAward(): bool
    {
        return $this->type === AwardType::Day;
    }

    /**
     * A best N category award can require drivers to race at least N races to qualify.
     * Drivers with fewer races are ranked after the qualified ones.
     */
    public function requiresMinimumRaces(): bool
    {
        return $this->isCategoryAward()
            && $this->ranking_mode === AwardRankingMode::BestN
            && $this->best_n_is_minimum;
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    protected function casts(): array
    {
        return [
            'type' => AwardType::class,
            'ranking_mode' => AwardRankingMode::class,
            'wildcard_filter' => WildcardFilter::class,
            'best_n' => 'integer',
            'best_n_is_minimum' => 'boolean',
            'published_at' => 'datetime',
        ];
    }
}
