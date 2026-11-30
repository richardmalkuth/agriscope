<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Notifications\OrganizationInvitationIssued;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationAccessReviewController extends Controller
{
    private function organization(Request $request, int $organizationId): Organization
    {
        $active = $request->attributes->get('activeOrganization');
        abort_unless($active instanceof Organization && $active->getKey() === $organizationId, 404);
        Gate::authorize('reviewAccess', $active);

        return $active;
    }

    public function index(Request $request, int $organizationId): Response
    {
        $organization = $this->organization($request, $organizationId);

        $members = User::query()->whereAttachedTo($organization, 'organizations')
            ->with('roles')->orderBy('name')->orderBy('id')
            ->simplePaginate(25, ['id', 'name', 'email'])
            ->through(fn (User $user): array => [
                ...$user->only('id', 'name', 'email'),
                'roles' => $user->getRoleNames()->sort()->values(),
            ]);

        return Inertia::render('access-reviews', [
            'organization' => $organization->only('id', 'name'),
            'members' => $members,
            'roles' => Organization::INTERNAL_ACCESS_ROLES,
            'invitations' => DB::table('organization_invitations')->whereNull('customer_id')->where('organization_id', $organizationId)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('id')->get(['id', 'email', 'role']),
            'pending' => DB::table('organization_access_requests as r')->join('users as u', 'u.id', '=', 'r.user_id')
                ->where('r.organization_id', $organizationId)->where('r.status', 'pending')->orderBy('r.id')
                ->get(['r.id', 'u.name', 'u.email', 'r.description']),
        ]);
    }

    public function createInvitation(Request $request, int $organizationId): Response
    {
        return Inertia::render('member-invitation', [
            'organization' => $this->organization($request, $organizationId)->only('id', 'name'),
            'roles' => Organization::INTERNAL_ACCESS_ROLES,
        ]);
    }

    public function invite(Request $request, int $organizationId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['required', 'string', Rule::in(Organization::INTERNAL_ACCESS_ROLES)]]);
        DB::transaction(function () use ($request, $organization, $data): void {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $member = DB::table('organization_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
                ->where('m.organization_id', $organization->id)->where('m.portal_only', false)->where('u.email', $data['email'])->exists();
            $pending = DB::table('organization_invitations')->whereNull('customer_id')->where('organization_id', $organization->id)->where('email', $data['email'])
                ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
            if ($member || $pending) {
                throw ValidationException::withMessages(['email' => 'This address already has access or a pending invitation.']);
            }
            $id = DB::table('organization_invitations')->insertGetId(['organization_id' => $organization->id, 'email' => $data['email'],
                'role' => $data['role'], 'invited_by' => $request->user()->id, 'expires_at' => now()->addWeek(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('audit_events')->insert(['organization_id' => $organization->id, 'user_id' => $request->user()->id, 'action' => 'invitation.issued',
                'occurred_at' => now(), 'details' => json_encode(['invitation_id' => $id, 'granted_role' => $data['role']], JSON_THROW_ON_ERROR)]);
            Notification::route('mail', $data['email'])->notify(new OrganizationInvitationIssued($organization->name));
        });

        return to_route('access-reviews.index', $organizationId);
    }

    public function revoke(Request $request, int $organizationId, int $invitationId): RedirectResponse
    {
        $this->organization($request, $organizationId);
        DB::transaction(function () use ($request, $organizationId, $invitationId): void {
            $updated = DB::table('organization_invitations')->whereNull('customer_id')->where('organization_id', $organizationId)->where('id', $invitationId)
                ->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            abort_unless($updated === 1, 404);
            DB::table('audit_events')->insert(['organization_id' => $organizationId, 'user_id' => $request->user()->id, 'action' => 'invitation.revoked',
                'occurred_at' => now(), 'details' => json_encode(['invitation_id' => $invitationId], JSON_THROW_ON_ERROR)]);
        });

        return to_route('access-reviews.index', $organizationId);
    }

    public function decide(Request $request, int $organizationId, int $requestId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        DB::transaction(function () use ($request, $organization, $requestId): void {
            $query = DB::table('organization_access_requests')->where('organization_id', $organization->id)->where('id', $requestId);
            $pending = (clone $query)->lockForUpdate()->first();
            abort_unless($pending !== null, 404);
            abort_unless($pending->status === 'pending', 409);
            abort_if($pending->user_id === $request->user()->id, 403);
            $data = $request->validate([
                'decision' => ['required', Rule::in(['approved', 'declined'])],
                'granted_role' => ['exclude_unless:decision,approved', 'required', 'string', Rule::in(Organization::INTERNAL_ACCESS_ROLES)],
            ]);
            $role = $data['granted_role'] ?? null;
            if ($role !== null) {
                $applicant = User::where('id', $pending->user_id)->firstOrFail();
                $membership = DB::table('organization_memberships')->where('organization_id', $organization->id)
                    ->where('user_id', $applicant->id)->lockForUpdate()->first();
                abort_if($membership === null, 409);
                if ($applicant->getRoleNames()->diff(Organization::INTERNAL_ACCESS_ROLES)->isNotEmpty()) {
                    throw ValidationException::withMessages(['granted_role' => 'This account has a role outside internal access review.']);
                }
                $applicant->syncRoles([$role]);
            }
            $query->update(['status' => $data['decision'], 'reviewer_id' => $request->user()->id,
                'reviewed_at' => now(), 'updated_at' => now(), 'granted_role' => $role]);
            DB::table('audit_events')->insert(['organization_id' => $organization->id, 'user_id' => $request->user()->id,
                'action' => 'access_request.'.$data['decision'], 'occurred_at' => now(),
                'details' => json_encode(['request_id' => $requestId, 'applicant_id' => $pending->user_id, 'granted_role' => $role], JSON_THROW_ON_ERROR)]);
        });

        return to_route('access-reviews.index', $organizationId);
    }
}
