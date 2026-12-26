<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'), 'notice' => fn () => $request->session()->get('notice'),
            'auth' => [
                'user' => $request->user(),
            ],
            'administration' => Inertia::always(function () use ($request): array {
                $user = $request->user();
                $organization = $request->attributes->get('activeOrganization');
                $verified = $user?->hasVerifiedEmail();

                return [
                    'systemAccess' => $verified && $user->isSystemAdministrator()
                        ? ($user->hasSystemAccess() ? 'ready' : 'enroll') : null,
                    'canDraftHelp' => $verified && $user->canDraftHelp($organization),
                    'canManageOwnAccess' => $verified && $user->canManageOwnAccess($organization),
                    'canViewHelp' => $verified && $organization instanceof Organization && Gate::allows('viewHelp', $organization),
                    'canViewIntegrationMonitor' => $verified && $organization instanceof Organization && Gate::allows('viewIntegrationMonitor', $organization),
                    'canManageProductCatalog' => $verified && $organization instanceof Organization && Gate::allows('manageProductCatalog', $organization),
                    'canManageOperationalSites' => $verified && $organization instanceof Organization && Gate::allows('manageOperationalSites', $organization),
                    'canViewAudit' => $verified && $organization instanceof Organization && Gate::allows('viewAudit', $organization),
                    'canManageMembers' => $verified && $organization instanceof Organization && Gate::allows('reviewAccess', $organization),
                ];
            }),
            'organizationSwitcher' => Inertia::always(function () use ($request): array {
                $user = $request->user();

                return [
                    'options' => $user?->hasVerifiedEmail()
                        ? $user->selectableOrganizations()->orderBy('name')->orderBy('id')->get(['id', 'name'])
                        : [],
                    'activeId' => $user?->hasVerifiedEmail() ? $request->attributes->get('activeOrganization')?->getKey() : null,
                ];
            }),
            'workflowNavigation' => Inertia::always(function () use ($request): array {
                $organization = $request->attributes->get('activeOrganization');
                $available = $organization instanceof Organization && $request->user()?->hasVerifiedEmail();

                return [
                    'production' => $available && Gate::allows('viewProductionHistory', $organization),
                    'productionEntry' => $available && Gate::allows('enterWeeklyProduction', $organization),
                    'inspection' => $available && Gate::allows('viewOperationalIssues', $organization),
                    'inspectionPublication' => $available && Gate::allows('publishWeeklyInspections', $organization),
                    'inspectionUpload' => $available && Gate::allows('previewInspectionUpload', $organization),
                    'feedback' => $available && Gate::allows('viewFeedbackInbox', $organization),
                ];
            }),
            'customerDirectoryOrganizationId' => Inertia::always(function () use ($request): ?int {
                $organization = $request->attributes->get('activeOrganization');

                return $organization instanceof Organization && $request->user()?->hasVerifiedEmail() && Gate::allows('manageCustomers', $organization)
                    ? $organization->getKey() : null;
            }),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
