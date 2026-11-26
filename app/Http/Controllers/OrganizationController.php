<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public function index(Request $request): Response
    {
        $active = $request->attributes->get('activeOrganization');

        return Inertia::render('dashboard', [
            'organizations' => $request->user()->organizations()->orderBy('name')->get()
                ->map(fn (Organization $organization): array => $organization->only('id', 'name')),
            'activeOrganizationId' => $active?->getKey(),
            'canViewAudit' => $active && Gate::allows('viewAudit', $active),
        ]);
    }

    public function activate(Request $request, int $organizationId): RedirectResponse
    {
        $organization = $request->user()->organizations()->findOrFail($organizationId);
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
            'events' => DB::table('audit_events')->where('organization_id', $organizationId)
                ->orderByDesc('id')->limit(50)->get(['id', 'action', 'occurred_at']),
        ]);
    }
}
