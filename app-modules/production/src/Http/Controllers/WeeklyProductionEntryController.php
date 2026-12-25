<?php

namespace Modules\Production\Http\Controllers;

use App\Actions\ReportingCalendar;
use App\Models\HelpArticleVersion;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Production\Actions\SaveWeeklyProduction;

class WeeklyProductionEntryController
{
    private function organization(Request $request, int $organizationId): Organization
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === $organizationId, 404);
        Gate::authorize('enterWeeklyProduction', $organization);
        abort_if($request->user()->isPublicDemoParticipant($organization), 403);

        abort_if(DB::table('customer_product_specifications')->where('organization_id', $organization->id)->exists(), 403);

        return $organization;
    }

    private function draftKey(Request $request, int $organizationId): string
    {
        return 'weekly_entry.'.$request->user()->id.'.'.$organizationId;
    }

    public function create(Request $request, int $organizationId): Response
    {
        $organization = $this->organization($request, $organizationId);
        $draft = $request->session()->get($this->draftKey($request, $organizationId));
        $editing = $draft !== null && $request->query('edit') === $draft['token'];

        return Inertia::render('weekly-production-entry', [
            'organization' => $organization->only('id', 'name'),
            'hasEntryGuide' => Gate::allows('viewHelp', $organization) && HelpArticleVersion::published(HelpArticleVersion::PRODUCTION_ENTRY_GUIDE, 'staff')->exists(),
            'farms' => $organization->operationalSites()->whereRelation('type', 'name', 'Farm')->orderBy('name')->get(['id', 'name', 'code']),
            'items' => $organization->productSpecifications()->where('enabled', true)->orderBy('brand')->orderBy('packs_per_box')->get(['id', 'brand', 'pack_type', 'packs_per_box', 'nominal_box_weight_kg', 'grade']),
            'initial' => ['farm_id' => $editing ? $draft['farm_id'] : null, 'year' => $editing ? $draft['year'] : (int) now()->format('o'),
                'week' => $editing ? $draft['week'] : (int) now()->format('W'), 'boxes' => $editing ? array_column($draft['changes'], 'after', 'id') : []],
        ]);
    }

    public function preview(Request $request, int $organizationId, SaveWeeklyProduction $production): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $input = $request->validate(['farm_id' => ['required', 'integer', 'min:1'], 'year' => ['required', 'integer', 'between:1,9999'],
            'week' => ['required', 'integer', 'between:1,53'], 'boxes' => ['required', 'array'], 'boxes.*' => ['nullable', 'integer', 'min:0']]);
        $farmId = (int) $input['farm_id'];
        $year = (int) $input['year'];
        $week = (int) $input['week'];
        if ($week > (new ReportingCalendar($year))->weekCount) {
            throw ValidationException::withMessages(['week' => "Year {$year} has only 52 weeks."]);
        }
        $quantities = [];
        foreach ($input['boxes'] as $id => $quantity) {
            if (! is_int($id) || $id < 1) {
                throw ValidationException::withMessages(['entries' => 'Invalid product specification. Reload the entry form.']);
            }
            if ($quantity !== null) {
                $quantities[$id] = (string) (int) $quantity;
            }
        }
        $changes = DB::transaction(fn (): array => $production->preview($organization, $farmId, $year, $week, $quantities));
        if ($changes === []) {
            throw ValidationException::withMessages(['unchanged_quantities' => 'Enter at least one new or changed quantity. Blank quantities preserve the recorded values.']);
        }
        $token = (string) Str::uuid();
        $request->session()->put($this->draftKey($request, $organizationId), [
            'token' => $token, 'farm_id' => $farmId, 'year' => $year, 'week' => $week, 'changes' => $changes,
        ]);

        return to_route('production.entry.review', [$organizationId, $token]);
    }

    public function review(Request $request, int $organizationId, string $token): Response
    {
        $organization = $this->organization($request, $organizationId);
        $draft = $request->session()->get($this->draftKey($request, $organizationId));
        abort_unless($draft && $draft['token'] === $token, 404);

        return Inertia::render('weekly-production-review', [
            'organization' => $organization->only('id', 'name'),
            'farm' => $organization->operationalSites()->whereRelation('type', 'name', 'Farm')->findOrFail((int) $draft['farm_id'], ['id', 'code', 'name']),
            'draft' => $draft,
            'hasRecoveryGuide' => Gate::allows('viewHelp', $organization) && ($draft['outdated'] ?? false) && isset(HelpArticleVersion::published(HelpArticleVersion::PRODUCTION_ENTRY_GUIDE, 'staff')->first()?->sections[3]),
        ]);
    }

    public function confirm(Request $request, int $organizationId, string $token, SaveWeeklyProduction $production): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $key = $this->draftKey($request, $organizationId);
        $draft = $request->session()->get($key);
        abort_unless($draft && $draft['token'] === $token, 404);
        $review = to_route('production.entry.review', [$organizationId, $token]);
        if ($draft['outdated'] ?? false) {
            return $review->withErrors(['entries' => 'Edit the entries and preview them again before confirming.']);
        }
        try {
            $production->confirm($organization, $request->user()->id, $draft['farm_id'], $draft['year'], $draft['week'], $draft['changes']);
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['entries'])) {
                throw $exception;
            }
            $draft['outdated'] = true;
            $request->session()->put($key, $draft);

            return $review->withErrors($exception->errors());
        }
        $request->session()->forget($key);

        return to_route('production.report.show', ['organizationId' => $organizationId, 'year' => $draft['year'], 'week' => $draft['week'], 'farm_id' => $draft['farm_id']]);
    }
}
