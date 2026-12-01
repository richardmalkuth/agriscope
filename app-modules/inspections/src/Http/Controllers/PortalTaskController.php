<?php

namespace Modules\Inspections\Http\Controllers;

use App\Actions\CustomerPortalAccess;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PortalTaskController
{
    private function publishedTasks(Request $request, int $organizationId, int $customerId): Builder
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === $organizationId, 404);
        abort_unless(in_array('inspection', $organization->enabled_workflows, true), 403);
        $access = CustomerPortalAccess::forUser($organization->customers()->findOrFail($customerId), $request->user());

        return DB::table('customer_task_publications as publications')
            ->join('corrective_tasks as tasks', 'tasks.id', '=', 'publications.corrective_task_id')
            ->join('operational_issues as issues', 'issues.id', '=', 'tasks.operational_issue_id')
            ->where('issues.organization_id', $organizationId)->where('publications.customer_id', $customerId)
            ->whereColumn('publications.operational_site_id', 'issues.operational_site_id')
            ->whereIn('issues.operational_site_id', $access->sites()->select('id'))
            ->select(['tasks.id', 'tasks.required_action', 'tasks.due_date', 'tasks.status']);
    }

    public function index(Request $request, int $organizationId, int $customerId): Response
    {
        return Inertia::render('portal-tasks', ['organizationId' => $organizationId, 'customerId' => $customerId,
            'records' => $this->publishedTasks($request, $organizationId, $customerId)->orderBy('tasks.due_date')->orderBy('tasks.id')->simplePaginate(25)]);
    }

    public function show(Request $request, int $organizationId, int $customerId, int $taskId): Response
    {
        return Inertia::render('portal-task-show', ['organizationId' => $organizationId, 'customerId' => $customerId,
            'task' => $this->publishedTasks($request, $organizationId, $customerId)->where('tasks.id', $taskId)->firstOrFail()]);
    }
}
