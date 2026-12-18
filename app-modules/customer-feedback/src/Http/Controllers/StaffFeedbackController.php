<?php

namespace Modules\CustomerFeedback\Http\Controllers;

use App\Models\HelpArticleVersion;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\CustomerFeedback\Models\DeliveryFeedback;
use Modules\Inspections\Models\OperationalIssue;

class StaffFeedbackController
{
    private function organization(Request $request, int $organizationId): Organization
    {
        $org = $request->attributes->get('activeOrganization');
        abort_unless($org instanceof Organization && $org->id === $organizationId, 404);
        Gate::authorize('viewFeedbackInbox', $org);

        return $org;
    }

    public function index(Request $request, int $organizationId): Response
    {
        $org = $this->organization($request, $organizationId);

        return Inertia::render('feedback-index', ['organizationId' => $org->id, 'customer' => null, 'canSubmit' => false,
            'hasStaffGuide' => Gate::allows('viewHelp', $org) && HelpArticleVersion::published(HelpArticleVersion::STAFF_GUIDE, 'staff')->exists(),
            'records' => DeliveryFeedback::forOrganization($org)->latest('id')->simplePaginate(25, DeliveryFeedback::LIST_FIELDS)]);
    }

    public function show(Request $request, int $organizationId, int $feedbackId): Response
    {
        $org = $this->organization($request, $organizationId);

        $record = DeliveryFeedback::forOrganization($org)->findOrFail($feedbackId, DeliveryFeedback::DETAIL_FIELDS);
        $canRespond = Gate::allows('respondToFeedback', $org);
        $canViewIssues = Gate::allows('viewOperationalIssues', $org);
        $linkedIssueId = $canViewIssues ? OperationalIssue::where('organization_id', $organizationId)->where('source_feedback_id', $feedbackId)->value('id') : null;

        $canCreateIssue = $canViewIssues && ($request->user()->hasSystemAccess() || $request->user()->can('inspection.work'));
        $guide = Gate::allows('viewHelp', $org) ? HelpArticleVersion::published(HelpArticleVersion::STAFF_GUIDE, 'staff')->first() : null;

        return Inertia::render('feedback-show', [
            'organizationId' => $org->id, 'customer' => null, 'record' => $record,
            'linkedIssueId' => $linkedIssueId, 'canCreateIssue' => $canCreateIssue, 'canRespond' => $canRespond,
            'helpSections' => $guide?->visibleSections([
                'respond' => $canRespond && $record->responded_at === null,
                'link' => $canCreateIssue && $linkedIssueId === null,
                'issues' => $linkedIssueId !== null,
            ])->select(['anchor', 'heading']) ?? [],
        ]);
    }

    public function respond(Request $request, int $organizationId, int $feedbackId): RedirectResponse
    {
        $org = $this->organization($request, $organizationId);
        Gate::authorize('respondToFeedback', $org);
        $data = $request->validate(['response' => ['required', 'string', 'max:4000']]);
        DB::transaction(function () use ($org, $feedbackId, $data, $request) {
            $record = DeliveryFeedback::forOrganization($org)->lockForUpdate()->findOrFail($feedbackId);
            if ($record->responded_at !== null) {
                throw ValidationException::withMessages(['response' => 'This feedback already has a published response.']);
            }
            $record->response = $data['response'];
            $record->responder()->associate($request->user());
            $record->responded_at = now();
            $record->save();
            $record->audit('customer_feedback.responded', $request->user()->id);
        });

        return to_route('staff-feedback.show', [$org->id, $feedbackId]);
    }
}
