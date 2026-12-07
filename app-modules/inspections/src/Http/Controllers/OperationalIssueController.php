<?php

namespace Modules\Inspections\Http\Controllers;

use App\Models\HelpArticleVersion;
use App\Models\OperationalSite;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\CustomerFeedback\Models\DeliveryFeedback;
use Modules\Inspections\Models\CorrectiveTask;
use Modules\Inspections\Models\OperationalIssue;

class OperationalIssueController
{
    public function index(Request $request, int $organizationId): Response
    {
        return Inertia::render('issues-index', ['organizationId' => $organizationId,
            'canRecord' => $request->user()->hasSystemAccess() || $request->user()->can('inspection.work'),
            'hasStaffGuide' => HelpArticleVersion::published(HelpArticleVersion::STAFF_GUIDE, 'staff')->exists(),
            'records' => OperationalIssue::where('organization_id', $organizationId)->with('site:id,name,code')
                ->withCount(['tasks', 'tasks as outstanding_tasks_count' => fn ($query) => $query->where('status', '!=', 'Closed')])
                ->latest('id')->simplePaginate(25)]);
    }

    public function create(Request $request, int $organizationId, ?int $feedbackId = null): Response|RedirectResponse
    {
        abort_unless($request->user()->hasSystemAccess() || $request->user()->can('inspection.work'), 403);

        $organization = Organization::findOrFail($organizationId);
        $sites = $organization->operationalSites()->orderBy('name');
        $source = null;
        if ($feedbackId !== null) {
            Gate::authorize('viewFeedbackInbox', $organization);
            $source = DeliveryFeedback::forOrganization($organization)->findOrFail($feedbackId);
            $linked = OperationalIssue::where('organization_id', $organizationId)->where('source_feedback_id', $feedbackId)->first();
            if ($linked) {
                return to_route('issues.show', [$organizationId, $linked->id]);
            }
            $sites->whereKey($source->operational_site_id);
        }

        return Inertia::render('issues-create', ['organizationId' => $organizationId, 'categories' => OperationalIssue::CATEGORIES,
            'severities' => OperationalIssue::SEVERITIES, 'sites' => $sites->get(['id', 'code', 'name']), 'source' => $source?->only('id', 'description', 'operational_site_id')]);
    }

    public function store(Request $request, int $organizationId, ?int $feedbackId = null): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->hasSystemAccess() || $actor->can('inspection.work'), 403);
        $issue = DB::transaction(function () use ($request, $organizationId, $actor, $feedbackId) {
            $source = null;
            $siteRules = ['required', 'integer', Rule::exists('operational_sites', 'id')->where('organization_id', $organizationId)->whereNull('archived_at')];
            if ($feedbackId !== null) {
                $organization = Organization::findOrFail($organizationId);
                Gate::authorize('viewFeedbackInbox', $organization);
                $source = DeliveryFeedback::where('organization_id', $organizationId)->lockForUpdate()->findOrFail($feedbackId);
                $linked = OperationalIssue::where('organization_id', $organizationId)->where('source_feedback_id', $feedbackId)->first();
                if ($linked) {
                    return $linked;
                }
                $siteRules[] = Rule::in([$source->operational_site_id]);
            }
            $data = $request->validate([
                'operational_site_id' => $siteRules,
                'category' => ['required', Rule::in(OperationalIssue::CATEGORIES)],
                'severity' => ['required', Rule::in(OperationalIssue::SEVERITIES)],
                'description' => ['required', 'string', 'max:4000'],
            ]);
            OperationalSite::where('organization_id', $organizationId)->whereKey($data['operational_site_id'])->sharedLock()->firstOrFail();
            $issue = new OperationalIssue;
            $issue->source_feedback_id = $source?->id;
            $issue->forceFill($data + ['organization_id' => $organizationId, 'reported_by' => $actor->id])->save();
            $issue->audit($actor, 'operational_issue.recorded');

            return $issue;
        });

        return to_route('issues.show', [$organizationId, $issue->id]);
    }

    public function show(Request $request, int $organizationId, int $issueId): Response
    {
        $issue = OperationalIssue::where('organization_id', $organizationId)->with(['site:id,code,name', 'reporter:id,name', 'tasks' => fn ($tasks) => $tasks->with('assignee:id,name')->orderBy('id')])->findOrFail($issueId);
        $sourceFeedbackId = Gate::allows('viewFeedbackInbox', $request->attributes->get('activeOrganization')) ? $issue->source_feedback_id : null;
        $actor = $request->user();
        $issue->tasks->each(fn (CorrectiveTask $task) => $task->setAttribute('next_statuses', $task->nextStatuses($actor)));
        $canAssign = $actor->hasSystemAccess() || $actor->can('inspection.manage-tasks');
        $transitions = $issue->tasks->pluck('next_statuses')->flatten();
        $canSubmit = $transitions->contains('In Progress') || $transitions->contains('Pending Verification');
        $canVerify = $transitions->contains('Closed');
        $topics = array_keys(array_filter([
            HelpArticleVersion::STAFF_ASSIGN_TASK => $canAssign,
            HelpArticleVersion::STAFF_SUBMIT_EVIDENCE => $canSubmit,
            HelpArticleVersion::STAFF_VERIFY_FIX => $canVerify,
        ]));
        $guide = HelpArticleVersion::published(HelpArticleVersion::STAFF_GUIDE, 'staff')->first();
        $history = DB::table('audit_events as event')->leftJoin('users', 'users.id', '=', 'event.user_id')
            ->leftJoin('task_completion_photos as photos', 'photos.audit_event_id', '=', 'event.id')
            ->where('event.organization_id', $organizationId)->where('event.operational_issue_id', $issueId)
            ->orderByDesc('event.id')->get(['event.id', 'event.occurred_at', 'event.action', 'event.details', 'users.name as actor', 'photos.audit_event_id as photo_event_id'])
            ->map(function (object $event) {
                $event->details = json_decode($event->details, true, flags: JSON_THROW_ON_ERROR);

                return $event;
            });

        return Inertia::render('issues-show', ['organizationId' => $organizationId, 'issue' => $issue, 'history' => $history, 'sourceFeedbackId' => $sourceFeedbackId,
            'requiresPhotoCode' => $actor->hasEnabledTwoFactorAuthentication(), 'csrfToken' => $request->session()->token(),
            'canAssign' => $canAssign,
            'helpSections' => $guide?->visibleSections(['manage' => $canAssign, 'work' => $canSubmit])
                ->whereIn('anchor', $topics)->select(['anchor', 'heading'])->values() ?? [],
        ]);
    }
}
