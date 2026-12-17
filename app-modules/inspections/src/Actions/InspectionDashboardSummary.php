<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Inspections\Models\CorrectiveTask;

final class InspectionDashboardSummary
{
    /** @return array{openIssues:int,openTasks:int} */
    public function data(Organization $organization): array
    {
        $openIssueQuery = DB::table('operational_issues as issues')
            ->where('issues.organization_id', $organization->id)
            ->where(function ($query): void {
                $query->whereNotExists(function ($tasks): void {
                    $tasks->selectRaw('1')->from('corrective_tasks as tasks')
                        ->whereColumn('tasks.operational_issue_id', 'issues.id');
                })->orWhereExists(function ($tasks): void {
                    $tasks->selectRaw('1')->from('corrective_tasks as tasks')
                        ->whereColumn('tasks.operational_issue_id', 'issues.id')
                        ->where('tasks.status', '!=', 'Closed');
                });
            });

        return [
            'openIssues' => $openIssueQuery->count(),
            'openTasks' => DB::table('corrective_tasks as tasks')
                ->join('operational_issues as issues', 'issues.id', '=', 'tasks.operational_issue_id')
                ->where('issues.organization_id', $organization->id)
                ->whereIn('tasks.status', CorrectiveTask::WORK_STATUSES)->count(),
        ];
    }
}
