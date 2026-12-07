<?php

namespace App\Models;

use Database\Factories\GrowerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'code'])]
class Grower extends Model
{
    /** @use HasFactory<GrowerFactory> */
    use HasFactory;

    use SoftDeletes;

    public const DELETED_AT = 'archived_at';

    /** @return BelongsToMany<Customer, $this> */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class);
    }

    /** @return HasMany<OperationalSite, $this> */
    public function sites(): HasMany
    {
        return $this->hasMany(OperationalSite::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
