<?php

namespace Modules\Inspections\Actions;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Inspections\Models\CorrectiveTask;

final class CorrectiveTaskQuery
{
    public const SCOPES = ['all', 'open', 'mine', 'review'];

    public function forRegister(int $organizationId, User $actor, string $scope, bool $overdue = false): Builder
    {
        $tasks = DB::table('corrective_tasks as tasks')
            ->join('operational_issues as issues', 'issues.id', '=', 'tasks.operational_issue_id')
            ->where('issues.organization_id', $organizationId);

        if ($scope === 'mine') {
            $tasks->where('tasks.assignee_id', $actor->id);
        }
        if ($scope === 'review') {
            return $tasks->where('tasks.status', 'Pending Verification')->where('tasks.assignee_id', '!=', $actor->id);
        }
        if ($scope === 'open' || $overdue) {
            $tasks->whereIn('tasks.status', CorrectiveTask::WORK_STATUSES);
        }
        if ($overdue) {
            $tasks->where('tasks.due_date', '<', today(InspectionUploadWindow::TIMEZONE)->toDateString());
        }

        return $tasks;
    }
}
