<?php

namespace Modules\Inspections\Models;

use App\Models\OperationalSite;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Hidden(['source_feedback_id'])]
class OperationalIssue extends Model
{
    public const CATEGORIES = ['Product Quality', 'Personnel Handling', 'Equipment Issues', 'Process Compliance', 'Other'];

    public const SEVERITIES = ['Minor', 'Major', 'Critical'];

    protected function casts(): array
    {
        return ['source_defect_codes' => 'array'];
    }

    /** @return BelongsTo<OperationalSite,$this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(OperationalSite::class, 'operational_site_id')->withTrashed();
    }

    /** @return BelongsTo<User,$this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by')->withTrashed();
    }

    /** @return HasMany<CorrectiveTask,$this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(CorrectiveTask::class);
    }

    /** @param array<string,int|string|list<string>|null> $details */
    public function audit(User $actor, string $action, array $details = []): int
    {
        return DB::table('audit_events')->insertGetId(['organization_id' => $this->organization_id, 'operational_issue_id' => $this->id,
            'user_id' => $actor->id, 'action' => $action, 'occurred_at' => now(), 'details' => json_encode($details, JSON_THROW_ON_ERROR)]);
    }
}
