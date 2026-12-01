<?php

namespace App\Http\Controllers;

use App\Actions\CustomerPortalAccess;
use App\Models\HelpArticleVersion;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HelpGuideController
{
    private function organization(Request $request, int $organizationId): Organization
    {
        $org = $request->attributes->get('activeOrganization');
        abort_unless($org instanceof Organization && $org->id === $organizationId, 404);

        return $org;
    }

    public function staff(Request $request, int $organizationId): Response
    {
        $org = $this->organization($request, $organizationId);
        $inbox = Gate::allows('viewFeedbackInbox', $org);
        $issues = Gate::allows('viewOperationalIssues', $org);
        abort_unless($inbox || $issues, 403);
        $actor = $request->user();
        $work = $issues && ($actor->hasSystemAccess() || $actor->can('inspection.work'));
        $manage = $issues && ($actor->hasSystemAccess() || $actor->can('inspection.manage-tasks'));

        return $this->guide(HelpArticleVersion::STAFF_GUIDE, 'staff', [
            'inbox' => $inbox, 'respond' => $inbox && Gate::allows('respondToFeedback', $org), 'link' => $inbox && $work, 'work' => $work, 'manage' => $manage,
            'issues' => $issues,
        ], $inbox ? route('staff-feedback.index', $org) : route('issues.index', $org), $inbox ? 'Customer feedback inbox' : 'Operational issues');
    }

    public function customer(Request $request, int $organizationId, int $customerId): Response
    {
        $org = $this->organization($request, $organizationId);
        $access = CustomerPortalAccess::forUser($org->customers()->findOrFail($customerId), $request->user());
        $feedback = in_array('customer-feedback', $org->enabled_workflows, true);
        $tasks = in_array('inspection', $org->enabled_workflows, true);
        abort_unless($feedback || $tasks, 403);

        return $this->guide(HelpArticleVersion::CUSTOMER_GUIDE, 'customer', ['submit' => $feedback && $access->canSubmitFeedback(), 'feedback' => $feedback, 'tasks' => $tasks], route('customers.portal.show', [$org, $customerId]), 'Customer portal');
    }

    /** @param array<string,bool> $access */
    private function guide(string $slug, string $audience, array $access, string $backUrl, string $backLabel): Response
    {
        $article = HelpArticleVersion::published($slug, $audience)->firstOrFail();
        $sections = collect($article->sections)->filter(fn (array $section) => $access[$section['access']] ?? false)
            ->map(fn (array $section) => ['heading' => $section['heading'], 'body' => $section['body']])->values();
        abort_if($sections->isEmpty(), 403);

        return Inertia::render('help-guide', ['guide' => $article->only('slug', 'title', 'version'), 'sections' => $sections, 'backUrl' => $backUrl, 'backLabel' => $backLabel]);
    }
}
