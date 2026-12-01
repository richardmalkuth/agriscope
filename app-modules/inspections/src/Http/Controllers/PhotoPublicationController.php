<?php

namespace Modules\Inspections\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Models\OperationalIssue;

class PhotoPublicationController
{
    private function issue(Request $request, int $organizationId, int $issueId): OperationalIssue
    {
        abort_unless($request->user()->hasSystemAccess() || $request->user()->can('inspection.manage-tasks'), 403);

        return OperationalIssue::where('organization_id', $organizationId)->with('site:id,grower_id')->findOrFail($issueId);
    }

    private function taskId(OperationalIssue $issue, int $eventId): int
    {
        $event = DB::table('audit_events as events')
            ->join('task_completion_photos as photos', 'photos.audit_event_id', '=', 'events.id')
            ->where('events.organization_id', $issue->organization_id)->where('events.operational_issue_id', $issue->id)
            ->where('events.id', $eventId)->firstOrFail(['events.details']);
        $details = json_decode($event->details, true, flags: JSON_THROW_ON_ERROR);

        return $issue->tasks()->findOrFail((int) $details['task_id'])->id;
    }

    private function recipients(OperationalIssue $issue, int $taskId): Builder
    {
        return DB::table('customer_task_publications as tasks')
            ->join('customer_site_publications as sites', function ($join) {
                $join->on('sites.customer_id', '=', 'tasks.customer_id')->on('sites.operational_site_id', '=', 'tasks.operational_site_id');
            })
            ->join('customers', 'customers.id', '=', 'sites.customer_id')
            ->where('sites.organization_id', $issue->organization_id)->where('sites.grower_id', $issue->site->grower_id)
            ->where('sites.operational_site_id', $issue->operational_site_id)->where('tasks.corrective_task_id', $taskId);
    }

    public function index(Request $request, int $organizationId, int $issueId, int $eventId): Response
    {
        $issue = $this->issue($request, $organizationId, $issueId);
        $taskId = $this->taskId($issue, $eventId);
        $customers = $this->recipients($issue, $taskId)->leftJoin('customer_photo_publications as photos', function ($join) use ($eventId) {
            $join->on('photos.customer_id', '=', 'tasks.customer_id')->where('photos.audit_event_id', $eventId);
        })->orderBy('customers.name')->orderBy('customers.id')->get(['customers.id', 'customers.name', 'photos.audit_event_id as publication']);

        return Inertia::render('photo-publications', compact('organizationId', 'issueId', 'taskId', 'eventId', 'customers'));
    }

    public function update(Request $request, int $organizationId, int $issueId, int $eventId, int $customerId): RedirectResponse
    {
        $issue = $this->issue($request, $organizationId, $issueId);
        $request->validate(['published' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $issue, $eventId, $customerId) {
            $taskId = $this->taskId($issue, $eventId);
            $customer = $this->recipients($issue, $taskId)->where('customers.id', $customerId)->lockForUpdate()->firstOrFail(['customers.name']);
            $key = ['customer_id' => $customerId, 'corrective_task_id' => $taskId, 'audit_event_id' => $eventId];
            $publications = DB::table('customer_photo_publications');
            $publish = $request->boolean('published');
            $changed = $publish ? $publications->insertOrIgnore($key) : $publications->where($key)->delete();
            if ($changed) {
                $issue->audit($request->user(), $publish ? 'completion_photo.published' : 'completion_photo.withdrawn', ['task_id' => $taskId, 'photo_event_id' => $eventId, 'customer_id' => $customerId, 'customer_name' => $customer->name]);
            }
        });

        return to_route('issues.photos.index', [$organizationId, $issueId, $eventId]);
    }
}
