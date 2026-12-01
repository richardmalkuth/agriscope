<?php

namespace App\Models;

use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property list<string> $enabled_workflows */
#[Fillable(['name'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    public const INTERNAL_ACCESS_ROLES = ['Viewer', 'Operations Manager', 'Data Encoder'];

    public const WORKFLOWS = [
        'production' => 'Production',
        'inspection' => 'Inspection',
        'customer-feedback' => 'Customer Feedback',
    ];

    /** @return HasMany<ProductSpecification, $this> */
    public function productSpecifications(): HasMany
    {
        return $this->hasMany(ProductSpecification::class);
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** @return HasMany<Grower, $this> */
    public function growers(): HasMany
    {
        return $this->hasMany(Grower::class);
    }

    /** @return HasMany<OperationalSite, $this> */
    public function operationalSites(): HasMany
    {
        return $this->hasMany(OperationalSite::class);
    }

    protected function casts(): array
    {
        return ['enabled_workflows' => 'array'];
    }
}
