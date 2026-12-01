<?php

namespace App\Http\Controllers;

use App\Actions\CustomerPortalAccess;
use App\Models\HelpArticleVersion;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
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

        return $this->guide($request, HelpArticleVersion::STAFF_GUIDE, 'staff', [
            'inbox' => $inbox, 'respond' => $inbox && Gate::allows('respondToFeedback', $org), 'link' => $inbox && $work, 'work' => $work, 'manage' => $manage,
            'issues' => $issues,
        ], $inbox ? route('staff-feedback.index', $org) : route('issues.index', $org), $inbox ? 'Customer feedback inbox' : 'Operational issues');
    }

    public function productionReport(Request $request, int $organizationId): Response
    {
        $org = $this->organization($request, $organizationId);
        Gate::authorize('viewProductionHistory', $org);

        return $this->guide($request, HelpArticleVersion::PRODUCTION_REPORT_GUIDE, 'staff', ['report' => true], route('production.report.show', $org), 'Weekly farm production report');
    }

    public function customer(Request $request, int $organizationId, int $customerId): Response
    {
        $org = $this->organization($request, $organizationId);
        $access = CustomerPortalAccess::forUser($org->customers()->findOrFail($customerId), $request->user());
        $feedback = in_array('customer-feedback', $org->enabled_workflows, true);
        $tasks = in_array('inspection', $org->enabled_workflows, true);
        abort_unless($feedback || $tasks, 403);

        return $this->guide($request, HelpArticleVersion::CUSTOMER_GUIDE, 'customer', ['submit' => $feedback && $access->canSubmitFeedback(), 'feedback' => $feedback, 'tasks' => $tasks], route('customers.portal.show', [$org, $customerId]), 'Customer portal');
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

        $query = $request->query('q') ?? '';
        abort_unless(is_string($query) && mb_strlen($query) <= 160, 422);
        $query = trim($query);
        $results = [];
        if ($query !== '') {
            $terms = preg_split('/\s+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($sections as $section) {
                if ($this->matches($section['heading'].' '.$section['body'], $terms)) {
                    $results[] = $this->result($section, $terms);
                }
            }
            if ($results === [] && $this->matches($article->title, $terms)) {
                $results[] = $this->result($sections->firstOrFail(), $terms);
            }
        }

        return Inertia::render('help-guide', [
            'guide' => $article->only('slug', 'title', 'version'),
            'guideUrl' => $request->url(),
            'sections' => $query === '' ? $sections : [],
            'query' => $query,
            'results' => $results,
            'sectionSelected' => $selectedAnchor !== null,
            'backUrl' => $backUrl,
            'backLabel' => $backLabel,
        ]);
    }

    /** @param list<string> $terms */
    private function matches(string $text, array $terms): bool
    {
        return $terms !== [] && Str::containsAll(mb_strtolower($text), $terms);
    }

    /**
     * @param  array{anchor:string,heading:string,body:string}  $section
     * @param  list<string>  $terms
     * @return array{anchor:string,heading:string,excerpt:string}
     */
    private function result(array $section, array $terms): array
    {
        $body = $section['body'];
        foreach ($terms as $term) {
            $position = mb_stripos($body, $term);
            if ($position !== false) {
                if ($position > 45) {
                    $body = '…'.mb_substr($body, $position - 45);
                }
                break;
            }
        }

        return ['anchor' => $section['anchor'], 'heading' => $section['heading'], 'excerpt' => Str::limit($body, 160, '…')];
    }
}
