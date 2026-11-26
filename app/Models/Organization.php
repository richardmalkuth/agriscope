<?php

namespace App\Models;

use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** @property list<string> $enabled_workflows */
#[Fillable(['name'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    public const INTERNAL_ACCESS_ROLES = ['Viewer', 'Operations Manager'];

    public const WORKFLOWS = [
        'production' => 'Production',
        'inspection' => 'Inspection',
        'customer-feedback' => 'Customer Feedback',
    ];

    protected function casts(): array
    {
        return ['enabled_workflows' => 'array'];
    }
}
