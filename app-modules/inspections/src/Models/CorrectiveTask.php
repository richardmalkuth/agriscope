<?php

namespace Modules\Inspections\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CorrectiveTask extends Model
{
    public const WORK_STATUSES = ['Open', 'Reopened', 'In Progress'];

    /** @return BelongsTo<User,$this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return list<string> */
    public function nextStatuses(User $actor): array
    {
        if (in_array($this->status, self::WORK_STATUSES, true)) {
            if ($actor->id !== $this->assignee_id || ! $actor->can('inspection.work')) {
                return [];
            }

            return $this->status === 'In Progress' ? ['Pending Verification'] : ['In Progress'];
        }
        if ($actor->id === $this->assignee_id || ! ($actor->hasSystemAccess() || $actor->can('inspection.manage-tasks'))) {
            return [];
        }

        return match ($this->status) {
            'Pending Verification' => ['Closed', 'Reopened'],
            'Closed' => ['Reopened'],
            default => [],
        };
    }
}
