<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Category extends Model
{
    use HasFactory;
    use HasUlids;
    use LogsActivity;

    protected $hidden = [
        'id',
    ];

    /**
     * The relationships that should always be loaded.
     *
     * @var array
     */
    protected $with = [
        'tire',
    ];

    protected $fillable = [
        'code',
        'name',
        'description',
        'enabled',
        'short_name',
        'championship_tire_id',
        'registration_price',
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
     * Get the championship
     *
     * @return BelongsTo<Championship, $this>
     */
    public function championship(): BelongsTo
    {
        return $this->belongsTo(Championship::class);
    }

    /**
     * @return HasMany<Participant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    /**
     * Get the selectable tire for the category
     *
     * @return HasOne<ChampionshipTire, $this>
     */
    public function tire(): HasOne
    {
        return $this->hasOne(ChampionshipTire::class, 'id', 'championship_tire_id');
    }

    /**
     * Filter for enabled categories
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }

    /**
     * Filter for disabled categories
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeDisabled($query)
    {
        return $query->where('enabled', false);
    }

    /**
     * Filter for enabled categories
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeSearch($query, $term)
    {
        return $query->where('enabled', true)
            ->where(function ($subQuery) use ($term) {
                return $subQuery->where('name', 'LIKE', "%{$term}%")
                    ->orWhere('description', 'LIKE', "%{$term}%");
            });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->dontLogIfAttributesChangedOnly(['updated_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Get the label to use for timekeep export
     */
    public function getTimekeepLabel(): string
    {
        return $this->short_name ?? $this->name;
    }

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'registration_price' => 'integer',
        ];
    }
}
