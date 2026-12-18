<?php

namespace App\Http\Controllers;

use App\Actions\CustomerPortalAccess;
use App\Actions\HelpGuideAccess;
use App\Actions\SearchGuideSections;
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
        Gate::authorize('viewHelp', $org);

        return $org;
    }

    public function staff(Request $request, int $organizationId): Response
    {
        $org = $this->organization($request, $organizationId);
        $access = HelpGuideAccess::staff($org, $request->user());
        abort_unless(in_array(true, $access, true), 403);
        $inbox = $access['inbox'];

        return $this->guide($request, HelpArticleVersion::STAFF_GUIDE, 'staff', $access, $inbox ? route('staff-feedback.index', $org) : route('issues.index', $org), $inbox ? 'Customer feedback inbox' : 'Operational issues');
    }

    public function productionEntry(Request $request, int $organizationId): Response
    {
        $org = $this->organization($request, $organizationId);
        Gate::authorize('enterWeeklyProduction', $org);

        return $this->guide($request, HelpArticleVersion::PRODUCTION_ENTRY_GUIDE, 'staff', ['entry' => true], route('production.entry.create', $org), 'Enter weekly production');
    }

    public function productionReport(Request $request, int $organizationId): Response
    {
        $org = $this->organization($request, $organizationId);
        Gate::authorize('viewProductionHistory', $org);

        return $this->guide($request, HelpArticleVersion::PRODUCTION_REPORT_GUIDE, 'staff', ['report' => true], route('production.report.show', $org), 'Farm Production Report');
    }

    public function customer(Request $request, int $organizationId, int $customerId): Response
    {
        $org = $this->organization($request, $organizationId);
        $access = CustomerPortalAccess::forUser($org->customers()->findOrFail($customerId), $request->user());
        $sections = HelpGuideAccess::customer($org, $access);
        abort_unless(in_array(true, $sections, true), 403);

        return $this->guide($request, HelpArticleVersion::CUSTOMER_GUIDE, 'customer', $sections, route('customers.portal.show', [$org, $customerId]), 'Customer portal');
    }

    /** @param array<string,bool> $access */
    private function guide(Request $request, string $slug, string $audience, array $access, string $backUrl, string $backLabel): Response
    {
        $article = HelpArticleVersion::published($slug, $audience)->firstOrFail();
        $sections = $article->visibleSections($access);
        abort_if($sections->isEmpty(), 403);
        $selectedAnchor = $request->query('section');
        if ($selectedAnchor !== null) {
            $sections = $sections->whereStrict('anchor', $selectedAnchor)->values();
            abort_if($sections->isEmpty(), 404);
        }

        $query = SearchGuideSections::query($request);

        return Inertia::render('help-guide', [
            'guide' => $article->only('slug', 'title', 'version'),
            'guideUrl' => $request->url(),
            'sections' => $query === '' ? $sections : [],
            'query' => $query,
            'results' => SearchGuideSections::search($article->title, $sections, $query),
            'sectionSelected' => $selectedAnchor !== null,
            'backUrl' => $backUrl,
            'backLabel' => $backLabel,
        ]);
    }
}
