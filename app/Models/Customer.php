<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    use SoftDeletes;

    public const DELETED_AT = 'archived_at';

    public const ROLE = 'Customer';

    public const ADMINISTRATOR = 'Customer Administrator';

    public const PORTAL_ROLES = [self::ROLE, self::ADMINISTRATOR, 'Customer Operational Site User', 'Customer Viewer'];

    /** @return Builder<OperationalSite> */
    public function eligibleSites(): Builder
    {
        return OperationalSite::where('organization_id', $this->organization_id)
            ->whereIn('grower_id', $this->growers()->select('growers.id'));
    }

    /** @return BelongsToMany<Grower, $this> */
    public function growers(): BelongsToMany
    {
        return $this->belongsToMany(Grower::class);
    }

    /** @return HasMany<CustomerContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
