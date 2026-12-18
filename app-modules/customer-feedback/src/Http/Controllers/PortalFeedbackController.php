<?php

namespace Modules\CustomerFeedback\Http\Controllers;

use App\Actions\CustomerPortalAccess;
use App\Models\HelpArticleVersion;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\CustomerFeedback\Models\DeliveryFeedback;

class PortalFeedbackController
{
    private function access(Request $request, int $organizationId, int $customerId, bool $lock = false): CustomerPortalAccess
    {
        $org = $request->attributes->get('activeOrganization');
        abort_unless($org instanceof Organization && $org->id === $organizationId, 404);
        abort_unless(in_array('customer-feedback', $org->enabled_workflows, true), 403);
        $query = $org->customers();
        if ($lock) {
            $query->lockForUpdate();
        }

        return CustomerPortalAccess::forUser($query->findOrFail($customerId), $request->user());
    }

    public function index(Request $request, int $organizationId, int $customerId): Response
    {
        $access = $this->access($request, $organizationId, $customerId);

        $guide = Gate::allows('viewHelp', $access->customer->organization) ? HelpArticleVersion::published(HelpArticleVersion::CUSTOMER_GUIDE, 'customer')->first() : null;
        $canSubmit = $access->canSubmitFeedback();

        return Inertia::render('feedback-index', [
            'helpSections' => $guide?->visibleSections(['submit' => $canSubmit, 'feedback' => true])
                ->select(['anchor', 'heading']) ?? [],
            'organizationId' => $organizationId, 'customer' => $access->customer->only('id', 'name'), 'canSubmit' => $canSubmit,
            'records' => DeliveryFeedback::forPortal($access)->latest('id')->simplePaginate(25, DeliveryFeedback::LIST_FIELDS),
        ]);
    }

    public function create(Request $request, int $organizationId, int $customerId): Response
    {
        $access = $this->access($request, $organizationId, $customerId);
        abort_unless($access->canSubmitFeedback(), 403);

        return Inertia::render('feedback-create', [
            'organizationId' => $organizationId, 'customer' => $access->customer->only('id', 'name'),
            'sites' => $access->sites()->orderBy('name')->orderBy('id')->get(['id', 'name', 'code']),
        ]);
    }

    public function store(Request $request, int $organizationId, int $customerId): RedirectResponse
    {
        $feedback = DB::transaction(function () use ($request, $organizationId, $customerId) {
            $access = $this->access($request, $organizationId, $customerId, true);
            abort_unless($access->canSubmitFeedback(), 403);
            $data = $request->validate(['operational_site_id' => ['required', 'integer'], 'description' => ['required', 'string', 'max:4000']]);
            $site = $access->sites()->sharedLock()->findOrFail((int) $data['operational_site_id']);
            $feedback = new DeliveryFeedback;
            $feedback->organization_id = $site->organization_id;
            $feedback->customer()->associate($access->customer);
            $feedback->operational_site_id = $site->id;
            $feedback->description = $data['description'];
            $feedback->submitter()->associate($request->user());
            $feedback->save();
            $feedback->audit('customer_feedback.submitted', $request->user()->id);

            return $feedback;
        });

        return to_route('portal-feedback.show', [$organizationId, $customerId, $feedback->id]);
    }

    public function show(Request $request, int $organizationId, int $customerId, int $feedbackId): Response
    {
        $access = $this->access($request, $organizationId, $customerId);

        return Inertia::render('feedback-show', ['organizationId' => $organizationId, 'customer' => $access->customer->only('id', 'name'),
            'record' => DeliveryFeedback::forPortal($access)->findOrFail($feedbackId, DeliveryFeedback::DETAIL_FIELDS), 'canRespond' => false]);
    }
}
