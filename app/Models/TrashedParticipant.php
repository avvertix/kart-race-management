<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\RegistrationCostData;
use App\Models\Category as ModelsCategory;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrashedParticipant extends Model
{
    use HasFactory;
    use HasUlids;

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'bib',
        'category',
        'category_id',
        'first_name',
        'last_name',
        'added_by',
        'confirmed_at',
        'consents',
        'race_id',
        'championship_id',
        'driver_licence',
        'licence_type',
        'competitor_licence',
        'driver',
        'competitor',
        'mechanic',
        'vehicles',
        'use_bonus',
        'locale',
        'registration_completed_at',
        'cost',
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
     * Get the championship
     *
     * @return BelongsTo<Championship, $this>
     */
    public function championship(): BelongsTo
    {
        return $this->belongsTo(Championship::class);
    }

    /**
     * Get the race
     *
     * @return BelongsTo<Race, $this>
     */
    public function race(): BelongsTo
    {
        return $this->belongsTo(Race::class);
    }

    /**
     * Category
     *
     * @return BelongsTo<ModelsCategory, $this>
     */
    public function racingCategory(): BelongsTo
    {
        return $this->belongsTo(ModelsCategory::class, 'category_id', 'id');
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

    protected function engine(): Attribute
    {
        return Attribute::make(get: function ($value = null) {
            return $this->vehicles[0]['engine_manufacturer'] ?? null;
        });
    }

    protected function email(): Attribute
    {
        return Attribute::make(get: function ($value = null) {
            return $this->driver['email'] ?? null;
        });
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'licence_type' => DriverLicence::class,
            'driver' => 'encrypted:json',
            'competitor' => 'encrypted:json',
            'mechanic' => 'encrypted:json',
            'vehicles' => AsCollection::class,
            'confirmed_at' => 'datetime',
            'registration_completed_at' => 'datetime',
            'consents' => AsArrayObject::class,
            'use_bonus' => 'boolean',
            'cost' => RegistrationCostData::class,
        ];
    }
}
