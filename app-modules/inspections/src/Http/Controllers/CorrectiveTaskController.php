<?php

namespace Modules\Inspections\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Models\CorrectiveTask;
use Modules\Inspections\Models\OperationalIssue;

class CorrectiveTaskController
{
    public function index(Request $request, int $organizationId): Response
    {
        $filters = $request->validate([
            'scope' => ['sometimes', Rule::in(['all', 'mine', 'review'])],
            'overdue' => ['sometimes', 'boolean'],
        ]);
        $scope = $filters['scope'] ?? 'all';
        $overdue = $scope !== 'review' && $request->boolean('overdue');
        $actor = $request->user();
        $canReview = $actor->hasSystemAccess() || $actor->can('inspection.manage-tasks');
        abort_if($scope === 'review' && ! $canReview, 403);

        $tasks = DB::table('corrective_tasks as tasks')
            ->join('operational_issues as issues', 'issues.id', '=', 'tasks.operational_issue_id')
            ->join('operational_sites as sites', 'sites.id', '=', 'issues.operational_site_id')
            ->join('users as assignees', 'assignees.id', '=', 'tasks.assignee_id')
            ->where('issues.organization_id', $organizationId)
            ->select(['tasks.id', 'tasks.operational_issue_id', 'tasks.required_action', 'tasks.status', 'tasks.due_date',
                'sites.code as site_code', 'sites.name as site_name', 'assignees.name as assignee_name']);

        if ($scope === 'mine') {
            $tasks->where('tasks.assignee_id', $actor->id);
        }
        if ($scope === 'review') {
            $tasks->where('tasks.status', 'Pending Verification')->where('tasks.assignee_id', '!=', $actor->id);
        }
        if ($overdue) {
            $tasks->where('tasks.due_date', '<', today()->toDateString())->whereIn('tasks.status', CorrectiveTask::WORK_STATUSES);
        }

        return Inertia::render('corrective-task-register', [
            'organizationId' => $organizationId,
            'scope' => $scope,
            'overdue' => $overdue,
            'canReview' => $canReview,
            'records' => $tasks->orderBy('tasks.due_date')->orderBy('tasks.id')->simplePaginate(25)->appends($filters),
        ]);
    }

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
                'photo' => ['bail', 'nullable', 'prohibited_unless:status,Pending Verification', 'file', 'max:2048', 'image', 'mimetypes:image/jpeg,image/png', 'dimensions:min_width=1,min_height=1'],
                'note' => ['required_if:status,Pending Verification,Reopened', 'nullable', 'string', 'max:4000']]);
            if ($task->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This task changed. Refresh the issue before continuing.']);
            }
            $previous = $task->status;
            $task->status = $data['status'];
            $task->revision++;
            $task->save();
            $eventId = $issue->audit($actor, 'corrective_task.transitioned', ['task_id' => $task->id, 'from' => $previous, 'to' => $task->status, 'note' => $data['note'] ?? null]);
            $photo = $data['photo'] ?? null;
            if ($photo instanceof UploadedFile) {
                $disk = Storage::disk('local');
                $directory = "organizations/{$issue->organization_id}/corrective-tasks/{$task->id}";
                $path = $directory.'/'.$photo->hashName();
                DB::afterRollBack(fn () => $disk->delete($path));
                if ($disk->putFileAs($directory, $photo, $photo->hashName(), 'private') === false) {
                    throw ValidationException::withMessages(['photo' => 'Could not save the photo. Please try again.']);
                }
                DB::table('task_completion_photos')->insert([
                    'audit_event_id' => $eventId, 'path' => $path, 'mime_type' => $photo->getMimeType(), 'size_bytes' => $photo->getSize(),
                ]);
            }
        });

        return to_route('issues.show', [$organizationId, $issueId]);
    }
}
