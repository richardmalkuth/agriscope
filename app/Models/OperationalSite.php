<?php

namespace App\Models;

use Database\Factories\OperationalSiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'operational_site_type_id', 'grower_id', 'code', 'box_farm_code'])]
class OperationalSite extends Model
{
    /** @use HasFactory<OperationalSiteFactory> */
    use HasFactory;

    use SoftDeletes;

    public const DELETED_AT = 'archived_at';

    /** @return HasMany<SubFarm, $this> */
    public function subFarms(): HasMany
    {
        return $this->hasMany(SubFarm::class, 'farm_id');
    }

    /** @return BelongsToMany<OperationalSite, $this> */
    public function farms(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'farm_facility_assignments', 'facility_id', 'farm_id')
            ->withPivot('packing_house_code', 'production_ph_code');
    }

    /** @return BelongsToMany<OperationalSite, $this> */
    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'farm_facility_assignments', 'farm_id', 'facility_id')
            ->withPivot('packing_house_code', 'production_ph_code');
    }

    /** @return BelongsTo<OperationalSiteType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(OperationalSiteType::class, 'operational_site_type_id');
    }

    /** @return BelongsTo<Grower, $this> */
    public function grower(): BelongsTo
    {
        return $this->belongsTo(Grower::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
