<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Str;
use Modules\Inspections\Models\OperationalIssue;

final class InspectionFollowUp
{
    public function __construct(private CorrectiveTaskQuery $tasks) {}

    /** @return array{open:int,overdue:int,pendingVerification:int,recentIssues:list<array{id:int,farm:string,reportingWeek:string,category:string,severity:string,description:string}>} */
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

        return [
            'open' => $this->tasks->forRegister($organization->id, $actor, 'open')->count(),
            'overdue' => $this->tasks->forRegister($organization->id, $actor, 'open', overdue: true)->count(),
            'pendingVerification' => $this->tasks->forRegister($organization->id, $actor, 'review')->count(),
            'recentIssues' => $recentIssues,
        ];
    }
}
