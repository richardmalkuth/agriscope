<?php

namespace App\Models;

use Database\Factories\OperationalSiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['name', 'operational_site_type_id', 'grower_id', 'code', 'paired_farm_id'])]
class OperationalSite extends Model
{
    /** @use HasFactory<OperationalSiteFactory> */
    use HasFactory;

    /** @return BelongsTo<OperationalSite, $this> */
    public function pairedFarm(): BelongsTo
    {
        return $this->belongsTo(self::class, 'paired_farm_id');
    }

    /** @return HasOne<OperationalSite, $this> */
    public function packingFacility(): HasOne
    {
        return $this->hasOne(self::class, 'paired_farm_id');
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
