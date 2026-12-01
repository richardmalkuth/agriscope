<?php

namespace Modules\Inspections\Http\Controllers;

use App\Models\Customer;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Models\OperationalIssue;

class TaskPublicationController
{
    private function issue(Request $request, int $organizationId, int $issueId): OperationalIssue
    {
        abort_unless($request->user()->hasSystemAccess() || $request->user()->can('inspection.manage-tasks'), 403);

        return OperationalIssue::where('organization_id', $organizationId)->with('site:id,grower_id,name,code')->findOrFail($issueId);
    }

    private function recipients(OperationalIssue $issue): Builder
    {
        return DB::table('customer_site_publications as sites')
            ->join('customers', 'customers.id', '=', 'sites.customer_id')
            ->where('sites.organization_id', $issue->organization_id)
            ->where('sites.operational_site_id', $issue->operational_site_id)
            ->where('sites.grower_id', $issue->site->grower_id);
    }

    public function index(Request $request, int $organizationId, int $issueId, int $taskId): Response
    {
        $issue = $this->issue($request, $organizationId, $issueId);
        $task = $issue->tasks()->findOrFail($taskId, ['id', 'required_action', 'due_date', 'status']);
        $customers = $this->recipients($issue)->leftJoin('customer_task_publications as published', function ($join) use ($taskId) {
            $join->on('published.customer_id', '=', 'sites.customer_id')->on('published.operational_site_id', '=', 'sites.operational_site_id')->where('published.corrective_task_id', $taskId);
        })->orderBy('customers.name')->orderBy('customers.id')->get(['customers.id', 'customers.name', 'published.corrective_task_id as publication']);

        return Inertia::render('task-publications', ['organizationId' => $organizationId, 'issueId' => $issueId, 'task' => $task, 'customers' => $customers]);
    }

    public function publish(Request $request, int $organizationId, int $issueId, int $taskId, int $customerId): RedirectResponse
    {
        return $this->setPublication($request, $organizationId, $issueId, $taskId, $customerId, true);
    }

    public function withdraw(Request $request, int $organizationId, int $issueId, int $taskId, int $customerId): RedirectResponse
    {
        return $this->setPublication($request, $organizationId, $issueId, $taskId, $customerId, false);
    }

    private function setPublication(Request $request, int $organizationId, int $issueId, int $taskId, int $customerId, bool $publish): RedirectResponse
    {
        DB::transaction(function () use ($request, $organizationId, $issueId, $taskId, $customerId, $publish) {
            $issue = $this->issue($request, $organizationId, $issueId);
            $issue->tasks()->findOrFail($taskId);
            $customer = Customer::where('organization_id', $organizationId)->lockForUpdate()->findOrFail($customerId);
            abort_unless($this->recipients($issue)->where('sites.customer_id', $customerId)->exists(), 404);
            $publications = DB::table('customer_task_publications');
            $key = ['customer_id' => $customerId, 'corrective_task_id' => $taskId, 'operational_site_id' => $issue->operational_site_id];
            $changed = $publish ? $publications->insertOrIgnore($key) : $publications->where($key)->delete();
            if ($changed) {
                $issue->audit($request->user(), $publish ? 'corrective_task.published' : 'corrective_task.withdrawn', ['customer_id' => $customerId, 'customer_name' => $customer->name, 'task_id' => $taskId]);
            }
        });

        return to_route('issues.tasks.publications.index', [$organizationId, $issueId, $taskId]);
    }
}
