<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Str;
use Modules\Inspections\Models\OperationalIssue;

final class InspectionFollowUp
{
    public function __construct(private CorrectiveTaskQuery $tasks) {}

    /** @return array{open:int,overdue:int,pendingVerification:int,overdueTasks:list<array{id:int,issueId:int,action:string,farm:string,dueDate:string,status:string}>,recentIssues:list<array{id:int,farm:string,reportingWeek:string,category:string,severity:string,description:string}>} */
    public function data(Organization $organization, User $actor): array
    {
        $issues = OperationalIssue::where('organization_id', $organization->id)
            ->whereNotNull('source_reporting_week')->with('site:id,name')
            ->latest('id')->limit(5)->get([
                'id', 'operational_site_id', 'source_reporting_week', 'category', 'custom_category', 'severity', 'description',
            ]);
        $recentIssues = [];
        foreach ($issues as $issue) {
            if ($issue->source_reporting_week === null) {
                continue;
            }

            $recentIssues[] = [
                'id' => $issue->id,
                'farm' => $issue->site->name,
                'reportingWeek' => $issue->source_reporting_week,
                'category' => $issue->custom_category ?? $issue->category,
                'severity' => $issue->severity,
                'description' => Str::limit($issue->description, 140),
            ];
        }

        $overdue = $this->tasks->forRegister($organization->id, $actor, 'open', overdue: true);
        $overdueTasks = array_values((clone $overdue)->join('operational_sites as sites', 'sites.id', '=', 'issues.operational_site_id')
            ->where('sites.organization_id', $organization->id)
            ->orderBy('tasks.due_date')->orderBy('tasks.id')->limit(5)
            ->get(['tasks.id', 'tasks.operational_issue_id', 'tasks.required_action', 'tasks.due_date', 'tasks.status', 'sites.name'])
            ->map(fn (object $task): array => [
                'id' => (int) $task->id, 'issueId' => (int) $task->operational_issue_id,
                'action' => Str::limit((string) $task->required_action, 140), 'farm' => (string) $task->name,
                'dueDate' => (string) $task->due_date, 'status' => (string) $task->status,
            ])->all());

        return [
            'open' => $this->tasks->forRegister($organization->id, $actor, 'open')->count(),
            'overdue' => $overdue->count(),
            'overdueTasks' => $overdueTasks,
            'pendingVerification' => $this->tasks->forRegister($organization->id, $actor, 'review')->count(),
            'recentIssues' => $recentIssues,
        ];
    }
}
