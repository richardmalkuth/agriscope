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

class HelpCenterController
{
    public function __invoke(Request $request, int $organizationId): Response
    {
        $org = $request->attributes->get('activeOrganization');
        abort_unless($org instanceof Organization && $org->id === $organizationId, 404);
        $actor = $request->user();
        $query = SearchGuideSections::query($request);
        $guides = [];
        $staffAccess = HelpGuideAccess::staff($org, $actor);
        if (in_array(true, $staffAccess, true)) {
            $this->includeGuide($guides, HelpArticleVersion::published(HelpArticleVersion::STAFF_GUIDE, 'staff')->first(), $staffAccess, route('help.staff', $org), $query);
        }
        if (Gate::allows('viewProductionHistory', $org)) {
            $this->includeGuide($guides, HelpArticleVersion::published(HelpArticleVersion::PRODUCTION_REPORT_GUIDE, 'staff')->first(), ['report' => true], route('help.production-report', $org), $query);
        }
        if (Gate::allows('enterWeeklyProduction', $org)) {
            $this->includeGuide($guides, HelpArticleVersion::published(HelpArticleVersion::PRODUCTION_ENTRY_GUIDE, 'staff')->first(), ['entry' => true], route('help.production-entry', $org), $query);
        }
        $memberships = CustomerPortalAccess::forOrganization($org, $actor);
        if ($memberships !== []) {
            $article = HelpArticleVersion::published(HelpArticleVersion::CUSTOMER_GUIDE, 'customer')->first();
            foreach ($memberships as $membership) {
                $this->includeGuide($guides, $article, HelpGuideAccess::customer($org, $membership), route('help.customer', [$org, $membership->customer]), $query, $membership->customer->name);
            }
        }

        return Inertia::render('help-center', ['organizationId' => $org->id, 'query' => $query, 'guides' => $guides]);
    }

    /**
     * @param  array<int,array{title:string,url:string,customer:?string,results:list<array{anchor:string,heading:string,excerpt:string}>}>  $guides
     * @param  array<string,bool>  $access
     */
    private function includeGuide(array &$guides, ?HelpArticleVersion $article, array $access, string $url, string $query, ?string $customer = null): void
    {
        if (! $article) {
            return;
        }
        $sections = $article->visibleSections($access);
        if ($sections->isEmpty()) {
            return;
        }
        $results = SearchGuideSections::search($article->title, $sections, $query);
        if ($query === '' || $results !== []) {
            $guides[] = ['title' => $article->title, 'url' => $url, 'customer' => $customer, 'results' => $results];
        }
    }
}
