<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'code'])]
class SubFarm extends Model
{
    use SoftDeletes;

    public const DELETED_AT = 'archived_at';

    /** @return BelongsTo<OperationalSite, $this> */
    public function farm(): BelongsTo
    {
        return $this->belongsTo(OperationalSite::class, 'farm_id');
    }
}
