<?php

namespace Modules\Inspections\Http\Controllers;

use App\Actions\CustomerPortalAccess;
use App\Actions\ReportingCalendar;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Actions\InspectionUploadWindow;
use Modules\Inspections\Actions\WeeklyInspectionPublication;

class WeeklyInspectionPublicationController
{
    public function index(Request $request, int $organizationId, WeeklyInspectionPublication $publication): Response
    {
        $organization = $this->forStaff($request, $organizationId);
        $latestClosed = now(InspectionUploadWindow::TIMEZONE)->subWeek()->format('o-\WW');
        $week = $this->closedWeek($request, $latestClosed);
        $weeks = DB::table('inspection_submissions')->where('organization_id', $organizationId)
            ->where('reporting_week', '<=', $latestClosed)->distinct()->pluck('reporting_week')
            ->push($latestClosed, $week)->unique()->sortDesc()->values();

        return Inertia::render('weekly-inspection-publication', [
            'organizationId' => $organizationId, 'week' => $week, 'weeks' => $weeks,
            'dates' => WeeklyInspectionPublication::dates($week),
            'farms' => $publication->staffRows($organization, $week),
        ]);
    }

    public function store(Request $request, int $organizationId, WeeklyInspectionPublication $publication): RedirectResponse
    {
        $organization = $this->forStaff($request, $organizationId);
        $week = $this->closedWeek($request);
        $input = $request->validate([
            'farm_ids' => ['required', 'array', 'list', 'min:1'],
            'farm_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        $farmIds = array_map('intval', $input['farm_ids']);
        $userId = $request->user()->id;

        DB::transaction(function () use ($organization, $week, $farmIds, $publication, $userId): void {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $rows = $publication->staffRows($organization, $week)->keyBy('id');
            foreach ($farmIds as $farmId) {
                $farm = $rows->get($farmId);
                if ($farm === null || $farm['boxes'] === 0) {
                    throw ValidationException::withMessages(['farm_ids' => 'Every selected farm must have confirmed inspections for this week.']);
                }
                if ($farm['published']) {
                    continue;
                }
                DB::table('inspection_weekly_publications')->insert([
                    'organization_id' => $organization->id, 'farm_id' => $farmId, 'reporting_week' => $week,
                    'published_by' => $userId, 'published_at' => now(),
                ]);
                DB::table('audit_events')->insert([
                    'organization_id' => $organization->id, 'user_id' => $userId,
                    'action' => 'inspection_week.published', 'occurred_at' => now(),
                    'details' => json_encode(['farm_id' => $farmId, 'week' => $week], JSON_THROW_ON_ERROR),
                ]);
            }
        }, 3);

        return to_route('inspection-publications.index', ['organizationId' => $organizationId, 'week' => $week]);
    }

    public function customer(Request $request, int $organizationId, int $customerId, WeeklyInspectionPublication $publication): Response
    {
        $organization = $this->activeOrganization($request, $organizationId);
        abort_unless(in_array('inspection', $organization->enabled_workflows, true), 404);
        $customer = $organization->customers()->findOrFail($customerId);
        $access = CustomerPortalAccess::forUser($customer, $request->user());

        return Inertia::render('customer-inspection-summaries', [
            'organizationId' => $organizationId, 'customer' => $customer->only('id', 'name'),
            'summaries' => $publication->customerRows($access),
        ]);
    }

    private function forStaff(Request $request, int $organizationId): Organization
    {
        $organization = $this->activeOrganization($request, $organizationId);
        Gate::authorize('publishWeeklyInspections', $organization);

        return $organization;
    }

    private function activeOrganization(Request $request, int $organizationId): Organization
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === $organizationId, 404);

        return $organization;
    }

    private function closedWeek(Request $request, ?string $default = null): string
    {
        $input = $request->validate([
            'week' => [$default === null ? 'required' : 'sometimes', 'string', 'regex:/^[0-9]{4}-W(0[1-9]|[1-4][0-9]|5[0-3])$/D'],
        ]);
        $week = $input['week'] ?? $default;
        $year = (int) substr($week, 0, 4);
        if ($year === 0 || (int) substr($week, -2) > (new ReportingCalendar($year))->weekCount
            || $week >= now(InspectionUploadWindow::TIMEZONE)->format('o-\WW')) {
            throw ValidationException::withMessages(['week' => 'Choose a closed reporting week (Asia/Manila).']);
        }

        return $week;
    }
}
