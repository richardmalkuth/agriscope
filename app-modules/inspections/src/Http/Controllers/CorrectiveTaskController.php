<?php

namespace Modules\Inspections\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Models\CorrectiveTask;
use Modules\Inspections\Models\OperationalIssue;

class CorrectiveTaskController
{
    /** @return Builder<User> */
    private function assignees(int $organizationId): Builder
    {
        return User::query()->whereNotNull('email_verified_at')->whereHas('organizations', fn ($orgs) => $orgs->where('organizations.id', $organizationId)->where('organization_memberships.portal_only', false))
            ->permission('inspection.work')->permission('inspection.view');
    }

    public function create(Request $request, int $organizationId, int $issueId): Response
    {
        abort_unless($request->user()->hasSystemAccess() || $request->user()->can('inspection.manage-tasks'), 403);
        $issue = OperationalIssue::where('organization_id', $organizationId)->findOrFail($issueId);

        return Inertia::render('corrective-task-create', ['organizationId' => $organizationId, 'issueId' => $issue->id,
            'assignees' => $this->assignees($organizationId)->orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request, int $organizationId, int $issueId): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->hasSystemAccess() || $actor->can('inspection.manage-tasks'), 403);
        $issue = OperationalIssue::where('organization_id', $organizationId)->findOrFail($issueId);
        $data = $request->validate(['assignee_id' => ['required', 'integer'], 'due_date' => ['required', 'date_format:Y-m-d'], 'required_action' => ['required', 'string', 'max:4000']]);
        if (! $this->assignees($organizationId)->whereKey($data['assignee_id'])->exists()) {
            throw ValidationException::withMessages(['assignee_id' => 'Select an eligible member of this organization.']);
        }
        DB::transaction(function () use ($data, $issue, $actor) {
            $task = new CorrectiveTask;
            $task->forceFill($data);
            $issue->tasks()->save($task);
            $issue->audit($actor, 'corrective_task.assigned', ['task_id' => $task->id, 'to' => 'Open', 'assignee_id' => $task->assignee_id, 'due_date' => $task->due_date]);
        });

        return to_route('issues.show', [$organizationId, $issueId]);
    }

    public function transition(Request $request, int $organizationId, int $issueId, int $taskId): RedirectResponse
    {
        $issue = OperationalIssue::where('organization_id', $organizationId)->findOrFail($issueId);
        DB::transaction(function () use ($issue, $taskId, $request) {
            $task = $issue->tasks()->lockForUpdate()->findOrFail($taskId);
            $actor = $request->user();
            $allowed = $task->nextStatuses($actor);
            abort_if($allowed === [], 403);
            $data = $request->validate(['status' => ['required', Rule::in($allowed)], 'revision' => ['required', 'integer'],
                'note' => ['required_if:status,Pending Verification,Reopened', 'nullable', 'string', 'max:4000']]);
            if ($task->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This task changed. Refresh the issue before continuing.']);
            }
            $previous = $task->status;
            $task->status = $data['status'];
            $task->revision++;
            $task->save();
            $issue->audit($actor, 'corrective_task.transitioned', ['task_id' => $task->id, 'from' => $previous, 'to' => $task->status, 'note' => $data['note'] ?? null]);
        });

        return to_route('issues.show', [$organizationId, $issueId]);
    }
}
