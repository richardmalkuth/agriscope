<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationAccessRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $active = $request->attributes->get('activeOrganization');
        abort_unless($user->canManageOwnAccess($active), 403);
        $member = $active && $user->organizations()->whereKey($active->id)->exists();

        return Inertia::render('access-requests', [
            'organization' => $member ? $active->only('id', 'name') : null,
            'history' => $member ? DB::table('organization_access_requests')->where('user_id', $user->id)
                ->where('organization_id', $active->id)->orderByDesc('id')->get(['id', 'description', 'status', 'granted_role']) : [],
            'invitations' => DB::table('organization_invitations as i')->join('organizations as o', 'o.id', '=', 'i.organization_id')
                ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
                ->where('i.email', $user->email)->whereNull('i.accepted_at')->whereNull('i.revoked_at')->where('i.expires_at', '>', now())
                ->orderByDesc('i.id')->get(['i.id', 'o.name', 'c.name as customer', 'i.role', 'i.expires_at']),
        ]);
    }

    public function create(Request $request, int $organizationId): Response
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization && $organization->getKey() === $organizationId && $request->user()->organizations()->whereKey($organizationId)->exists(), 404);
        abort_unless($request->user()->canManageOwnAccess($organization), 403);

        return Inertia::render('access-request-create', ['organization' => $organization->only('id', 'name')]);
    }

    public function store(Request $request, int $organizationId): RedirectResponse
    {
        abort_unless($request->attributes->get('activeOrganization')?->getKey() === $organizationId, 404);
        abort_unless($request->user()->canManageOwnAccess($request->attributes->get('activeOrganization')), 403);
        $data = $request->validate(['description' => ['required', 'string', 'max:255'], 'requested_role' => ['prohibited'], 'organization_id' => ['prohibited']]);
        $user = $request->user();
        DB::transaction(function () use ($user, $organizationId, $data): void {
            $membership = DB::table('organization_memberships')->where('organization_id', $organizationId)->where('user_id', $user->id)->lockForUpdate()->first();
            abort_if($membership === null, 404);
            abort_if($membership->portal_only, 403);
            $requests = DB::table('organization_access_requests')->where('organization_id', $organizationId)->where('user_id', $user->id);
            if ($requests->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['description' => 'Your previous request is still pending.']);
            }
            DB::table('organization_access_requests')->insert(['organization_id' => $organizationId, 'user_id' => $user->id,
                'description' => $data['description'], 'created_at' => now(), 'updated_at' => now()]);
        });

        return to_route('access-requests.index');
    }
}
