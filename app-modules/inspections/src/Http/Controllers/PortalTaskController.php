<?php

namespace Modules\Inspections\Http\Controllers;

use App\Actions\CustomerPortalAccess;
use App\Actions\VerifySensitiveActionCode;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Models\TaskCompletionPhoto;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    private function publishedPhotoIds(Builder $tasks): Builder
    {
        return $tasks->join('customer_photo_publications as shared', function ($join) {
            $join->on('shared.customer_id', '=', 'publications.customer_id')->on('shared.corrective_task_id', '=', 'tasks.id');
        })->join('audit_events as event', 'event.id', '=', 'shared.audit_event_id')
            ->whereColumn('event.organization_id', 'issues.organization_id')->whereColumn('event.operational_issue_id', 'issues.id')
            ->select('shared.audit_event_id');
    }

    public function index(Request $request, int $organizationId, int $customerId): Response
    {
        return Inertia::render('portal-tasks', ['organizationId' => $organizationId, 'customerId' => $customerId,
            'records' => $this->publishedTasks($request, $organizationId, $customerId)->orderBy('tasks.due_date')->orderBy('tasks.id')->simplePaginate(25)]);
    }

    public function show(Request $request, int $organizationId, int $customerId, int $taskId): Response
    {
        $tasks = $this->publishedTasks($request, $organizationId, $customerId)->where('tasks.id', $taskId);
        $task = (clone $tasks)->firstOrFail();

        return Inertia::render('portal-task-show', ['organizationId' => $organizationId, 'customerId' => $customerId,
            'task' => $task, 'photoIds' => $this->publishedPhotoIds($tasks)->orderByDesc('shared.audit_event_id')->pluck('shared.audit_event_id'),
            'csrfToken' => $request->session()->token(), 'requiresPhotoCode' => $request->user()->hasEnabledTwoFactorAuthentication()]);
    }

    public function photo(Request $request, int $organizationId, int $customerId, int $taskId, int $eventId, VerifySensitiveActionCode $verification): StreamedResponse|RedirectResponse
    {
        $tasks = $this->publishedTasks($request, $organizationId, $customerId)->where('tasks.id', $taskId);
        $photo = TaskCompletionPhoto::whereIn('audit_event_id', $this->publishedPhotoIds($tasks))->findOrFail($eventId);
        if (! $verification->allows($request->user(), $request->input('authenticator_code'))) {
            return to_route('portal-tasks.show', [$organizationId, $customerId, $taskId])->withErrors(['photo_code_'.$eventId => 'Enter a fresh six-digit code from your authenticator.']);
        }

        return $photo->stream();
    }
}
