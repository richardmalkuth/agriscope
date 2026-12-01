<?php

namespace Modules\Inspections\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Models\CorrectiveTask;
use Modules\Inspections\Models\OperationalIssue;

class OperationalIssueController
{
    public function index(Request $request, int $organizationId): Response
    {
        return Inertia::render('issues-index', ['organizationId' => $organizationId,
            'canRecord' => $request->user()->hasSystemAccess() || $request->user()->can('inspection.work'),
            'records' => OperationalIssue::where('organization_id', $organizationId)->with('site:id,name,code')
                ->withCount(['tasks', 'tasks as outstanding_tasks_count' => fn ($query) => $query->where('status', '!=', 'Closed')])
                ->latest('id')->simplePaginate(25)]);
    }

    public function create(Request $request, int $organizationId): Response
    {
        abort_unless($request->user()->hasSystemAccess() || $request->user()->can('inspection.work'), 403);

        return Inertia::render('issues-create', ['organizationId' => $organizationId, 'categories' => OperationalIssue::CATEGORIES,
            'severities' => OperationalIssue::SEVERITIES, 'sites' => Organization::findOrFail($organizationId)->operationalSites()->orderBy('name')->get(['id', 'code', 'name'])]);
    }

    public function store(Request $request, int $organizationId): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->hasSystemAccess() || $actor->can('inspection.work'), 403);
        $data = $request->validate(['operational_site_id' => ['required', 'integer', Rule::exists('operational_sites', 'id')->where('organization_id', $organizationId)],
            'category' => ['required', Rule::in(OperationalIssue::CATEGORIES)], 'severity' => ['required', Rule::in(OperationalIssue::SEVERITIES)], 'description' => ['required', 'string', 'max:4000']]);
        $issue = DB::transaction(function () use ($data, $organizationId, $actor) {
            $issue = new OperationalIssue;
            $issue->forceFill($data + ['organization_id' => $organizationId, 'reported_by' => $actor->id])->save();
            $issue->audit($actor, 'operational_issue.recorded');

            return $issue;
        });

        return to_route('issues.show', [$organizationId, $issue->id]);
    }

    public function show(Request $request, int $organizationId, int $issueId): Response
    {
        $issue = OperationalIssue::where('organization_id', $organizationId)->with(['site:id,code,name', 'reporter:id,name', 'tasks' => fn ($tasks) => $tasks->with('assignee:id,name')->orderBy('id')])->findOrFail($issueId);
        $actor = $request->user();
        $issue->tasks->each(fn (CorrectiveTask $task) => $task->setAttribute('next_statuses', $task->nextStatuses($actor)));
        $history = DB::table('audit_events as event')->leftJoin('users', 'users.id', '=', 'event.user_id')
            ->where('event.organization_id', $organizationId)->where('event.operational_issue_id', $issueId)
            ->orderByDesc('event.id')->get(['event.id', 'event.occurred_at', 'event.action', 'event.details', 'users.name as actor'])
            ->map(function (object $event) {
                $event->details = json_decode($event->details, true, flags: JSON_THROW_ON_ERROR);

                return $event;
            });

        return Inertia::render('issues-show', ['organizationId' => $organizationId, 'issue' => $issue, 'history' => $history,
            'canAssign' => $actor->hasSystemAccess() || $actor->can('inspection.manage-tasks')]);
    }
}
