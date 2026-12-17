<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Actions\InspectionDashboardSummary;
use Modules\Inspections\Actions\InspectionFollowUp;
use Modules\Inspections\Actions\InspectionReport;
use Modules\Production\Actions\ProductionDashboardSummary;

class OrganizationController extends Controller
{
    public function index(
        Request $request,
        InspectionFollowUp $inspectionFollowUp,
        InspectionDashboardSummary $inspectionDashboardSummary,
        ProductionDashboardSummary $productionDashboardSummary,
        InspectionReport $inspectionReport,
    ): Response {
        $active = $request->attributes->get('activeOrganization');
        $active = $active instanceof Organization ? $active : null;
        $canViewProduction = $active !== null && Gate::allows('viewProductionHistory', $active);
        $canViewInspection = $active !== null && Gate::allows('viewOperationalIssues', $active);
        $filters = $request->validate([
            'week' => ['sometimes', 'string', 'regex:/^(all|[0-9]{4}-W(?:0[1-9]|[1-4][0-9]|5[0-3]))$/D'],
            'production_week' => ['sometimes', 'string', 'regex:/^[0-9]{4}-W(?:0[1-9]|[1-4][0-9]|5[0-3])$/D'],
        ]);

        return Inertia::render('dashboard', [
            'portalCustomers' => $active ? $active->customers()->whereIn('id', DB::table('customer_users')->select('customer_id')
                ->where('organization_id', $active->id)->where('user_id', $request->user()->id))->orderBy('name')->get(['id', 'name']) : [],
            'inspectionMetrics' => $canViewInspection ? $inspectionReport->data($active, $request) : null,
            'productionSummary' => $canViewProduction ? $productionDashboardSummary->data($active, $filters['production_week'] ?? null) : null,
            'inspectionSummary' => $canViewInspection ? $inspectionDashboardSummary->data($active) : null,
            'inspectionFollowUp' => $active && Gate::allows('reviewCorrectiveTasks', $active)
                ? $inspectionFollowUp->data($active, $request->user()) : null,
        ]);
    }

    public function activate(Request $request, int $organizationId): RedirectResponse
    {
        $organization = $request->user()->selectableOrganizations()->findOrFail($organizationId);
        if ($request->session()->get('active_organization_id') !== $organization->getKey()) {
            DB::table('audit_events')->insert([
                'organization_id' => $organization->getKey(),
                'user_id' => $request->user()->getKey(),
                'action' => 'organization.selected',
                'occurred_at' => now(),
            ]);
            $request->session()->put('active_organization_id', $organization->getKey());
        }

        return to_route('dashboard');
    }

    public function audit(Request $request, int $organizationId): Response
    {
        $active = $request->attributes->get('activeOrganization');
        abort_unless($active && $active->getKey() === $organizationId, 404);
        Gate::authorize('viewAudit', $active);

        return Inertia::render('organization-audit', [
            'organizationName' => $active->name,
            'events' => DB::table('audit_events as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
                ->where('e.organization_id', $organizationId)->orderByDesc('e.id')->limit(50)
                ->get(['e.id', 'e.action', 'e.occurred_at', 'u.name as actor', 'e.details'])
                ->map(static function (object $event): array {
                    $details = json_decode($event->details ?? '{}', true, flags: JSON_THROW_ON_ERROR);

                    return ['id' => $event->id, 'action' => $event->action, 'occurred_at' => $event->occurred_at,
                        'actor' => $event->actor, 'granted_role' => $details['granted_role'] ?? null];
                }),
        ]);
    }
}
