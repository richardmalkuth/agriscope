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
use Modules\Inspections\Actions\InspectionUploadWindow;
use Modules\Inspections\Actions\WeeklyInspectionPublication;
use Modules\Inspections\Models\CorrectiveTask;
use Modules\Inspections\Models\OperationalIssue;

class OperationalIssueController
{
    public function createFromInspection(Request $request, int $organizationId, string $week, int $farmId): Response|RedirectResponse
    {
        return $this->create($request, $organizationId, farmWeek: $this->farmWeek($request, $organizationId, $week, $farmId, includeHandCounts: true));
    }

    public function storeFromInspection(Request $request, int $organizationId, string $week, int $farmId): RedirectResponse
    {
        return $this->store($request, $organizationId, farmWeek: $this->farmWeek($request, $organizationId, $week, $farmId));
    }

    /** @return array{farmId:int,week:string,farmCode:string,defects:list<array{code:string,name:string,handOccurrences:int,fingerCount:int}>} */
    private function farmWeek(Request $request, int $organizationId, string $week, int $farmId, bool $includeHandCounts = false): array
    {
        $actor = $request->user();
        abort_unless($actor->hasSystemAccess() || $actor->can('inspection.manage-tasks'), 403);
        abort_unless(InspectionUploadWindow::isClosed($week), 404);
        $farm = OperationalSite::where('organization_id', $organizationId)->whereRelation('type', 'name', 'Farm')->findOrFail($farmId);
        $boxes = (new WeeklyInspectionPublication)->boxes($organizationId)->where('s.reporting_week', $week)->where('b.farm_id', $farmId);
        $farmCode = (clone $boxes)->min('b.farm_code');
        abort_if($farmCode === null, 404);
        $defects = (clone $boxes)->join('inspection_box_defects as d', 'd.box_id', '=', 'b.id')
            ->leftJoin('inspection_defects as catalog', 'catalog.code', '=', 'd.code')
            ->groupBy('d.code', 'catalog.name')->select('d.code')
            ->selectRaw('coalesce(catalog.name, d.code) as name, sum(d.occurrences) as finger_count')->get();
        $handsByCode = [];
        if ($includeHandCounts && $defects->isNotEmpty()) {
            foreach ($boxes->select('b.id', 'b.sample')->lazyById(200, 'b.id', 'id') as $box) {
                $sample = json_decode($box->sample, true, flags: JSON_THROW_ON_ERROR);
                foreach ($sample['hands'] ?? [] as $hand) {
                    foreach (array_unique(array_column($hand['defects'] ?? [], 'code')) as $code) {
                        $handsByCode[$code] = ($handsByCode[$code] ?? 0) + 1;
                    }
                }
            }
        }
        $options = $defects->map(fn (object $defect): array => [
            'code' => (string) $defect->code, 'name' => (string) $defect->name,
            'handOccurrences' => $handsByCode[$defect->code] ?? 0, 'fingerCount' => (int) $defect->finger_count,
        ])->sortBy([['handOccurrences', 'desc'], ['fingerCount', 'desc'], ['code', 'asc']])->all();

        return ['farmId' => $farm->id, 'farmCode' => (string) $farmCode, 'week' => $week, 'defects' => array_values($options)];
    }

    public function index(Request $request, int $organizationId): Response
    {
        return Inertia::render('issues-index', ['organizationId' => $organizationId,
            'canRecord' => $request->user()->hasSystemAccess() || $request->user()->can('inspection.work'),
            'hasStaffGuide' => Gate::allows('viewHelp', $request->attributes->get('activeOrganization')) && HelpArticleVersion::published(HelpArticleVersion::STAFF_GUIDE, 'staff')->exists(),
            'records' => OperationalIssue::where('organization_id', $organizationId)->with('site:id,name,code')
                ->withCount(['tasks', 'tasks as outstanding_tasks_count' => fn ($query) => $query->where('status', '!=', 'Closed')])
                ->latest('id')->simplePaginate(25)]);
    }

    /** @param  array{farmId:int,week:string,farmCode:string,defects:list<array{code:string,name:string,handOccurrences:int,fingerCount:int}>}|null  $farmWeek */
    public function create(Request $request, int $organizationId, ?int $feedbackId = null, ?array $farmWeek = null): Response|RedirectResponse
    {
        abort_unless($request->user()->hasSystemAccess() || $request->user()->can('inspection.work'), 403);

        $organization = Organization::findOrFail($organizationId);
        $sites = $organization->operationalSites()->orderBy('name');
        $source = null;
        if ($farmWeek !== null) {
            $sites->whereKey($farmWeek['farmId']);
        }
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
            'severities' => OperationalIssue::SEVERITIES, 'sites' => $sites->get(['id', 'code', 'name']), 'source' => $source?->only('id', 'description', 'operational_site_id'),
            'farmWeek' => $farmWeek]);
    }

    /** @param  array{farmId:int,week:string,farmCode:string,defects:list<array{code:string,name:string,handOccurrences:int,fingerCount:int}>}|null  $farmWeek */
    public function store(Request $request, int $organizationId, ?int $feedbackId = null, ?array $farmWeek = null): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->hasSystemAccess() || $actor->can('inspection.work'), 403);
        $issue = DB::transaction(function () use ($request, $organizationId, $actor, $feedbackId, $farmWeek) {
            $source = null;
            $siteRules = ['required', 'integer', Rule::exists('operational_sites', 'id')->where('organization_id', $organizationId)->whereNull('archived_at')];
            if ($farmWeek !== null) {
                $siteRules[] = Rule::in([$farmWeek['farmId']]);
            }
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
                'custom_category' => ['exclude_unless:category,Other', 'required', 'string', 'max:100'],
                'severity' => ['required', Rule::in(OperationalIssue::SEVERITIES)],
                'description' => ['required', 'string', 'max:4000'],
                'source_defect_codes' => $farmWeek === null ? ['prohibited'] : ['sometimes', 'array', 'list'],
                'source_defect_codes.*' => ['bail', 'required', 'string', 'distinct:strict', Rule::in(array_column($farmWeek['defects'] ?? [], 'code'))],
            ], [
                'source_defect_codes.*.in' => 'Select only defects recorded for this farm and week.',
                'source_defect_codes.*.distinct' => 'Select each defect once.',
            ]);
            OperationalSite::where('organization_id', $organizationId)->whereKey($data['operational_site_id'])->sharedLock()->firstOrFail();
            $issue = new OperationalIssue;
            $issue->source_feedback_id = $source?->id;
            $issue->source_reporting_week = $farmWeek['week'] ?? null;
            $issue->forceFill($data + ['organization_id' => $organizationId, 'reported_by' => $actor->id])->save();
            $issue->audit($actor, 'operational_issue.recorded', $farmWeek === null ? [] : [
                'farm_id' => $farmWeek['farmId'], 'reporting_week' => $farmWeek['week'], 'defect_codes' => $issue->source_defect_codes ?? [],
            ]);

            return $issue;
        });

        return to_route('issues.show', [$organizationId, $issue->id]);
    }

    public function show(Request $request, int $organizationId, int $issueId): Response
    {
        $issue = OperationalIssue::where('organization_id', $organizationId)->with(['site:id,code,name', 'reporter:id,name', 'tasks' => fn ($tasks) => $tasks->with('assignee:id,name')->orderBy('id')])->findOrFail($issueId);
        $sourceFeedbackId = Gate::allows('viewFeedbackInbox', $request->attributes->get('activeOrganization')) ? $issue->source_feedback_id : null;
        $sourceDefectCodes = $issue->source_defect_codes ?? ($issue->source_defect_code === null ? [] : [$issue->source_defect_code]);
        $reportFarmCode = $issue->source_reporting_week === null ? null : (new WeeklyInspectionPublication)->boxes($organizationId)
            ->where('s.reporting_week', $issue->source_reporting_week)->where('b.farm_id', $issue->operational_site_id)->min('b.farm_code');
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
        $guide = Gate::allows('viewHelp', $request->attributes->get('activeOrganization')) ? HelpArticleVersion::published(HelpArticleVersion::STAFF_GUIDE, 'staff')->first() : null;
        $history = DB::table('audit_events as event')->leftJoin('users', 'users.id', '=', 'event.user_id')
            ->leftJoin('task_completion_photos as photos', 'photos.audit_event_id', '=', 'event.id')
            ->where('event.organization_id', $organizationId)->where('event.operational_issue_id', $issueId)
            ->orderByDesc('event.id')->get(['event.id', 'event.occurred_at', 'event.action', 'event.details', 'users.name as actor', 'photos.audit_event_id as photo_event_id'])
            ->map(function (object $event) {
                $event->details = json_decode($event->details, true, flags: JSON_THROW_ON_ERROR);

                return $event;
            });

        return Inertia::render('issues-show', ['organizationId' => $organizationId, 'issue' => $issue, 'history' => $history, 'sourceFeedbackId' => $sourceFeedbackId,
            'requiresPhotoCode' => $actor->requiresSensitiveActionCode(), 'csrfToken' => $request->session()->token(),
            'canUploadCompletionPhoto' => (bool) config('demo.completion_photo_uploads'),
            'canAssign' => $canAssign, 'reportFarmCode' => $reportFarmCode, 'sourceDefectCodes' => $sourceDefectCodes,
            'helpSections' => $guide?->visibleSections(['manage' => $canAssign, 'work' => $canSubmit])
                ->whereIn('anchor', $topics)->select(['anchor', 'heading'])->values() ?? [],
        ]);
    }
}
