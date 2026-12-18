<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrganizationInvitationController extends Controller
{
    public function accept(Request $request, int $invitationId): RedirectResponse
    {
        $user = $request->user();
        $active = $request->attributes->get('activeOrganization');
        DB::transaction(function () use ($user, $invitationId, $active): void {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->hasVerifiedEmail(), 403);
            $invite = DB::table('organization_invitations')->where('id', $invitationId)
                ->where('email', $user->email)->whereNull('accepted_at')->whereNull('revoked_at')
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_if($invite === null, 404);
            abort_unless($user->canManageOwnAccess($active), 403);

            $previousTeam = getPermissionsTeamId();
            try {
                setPermissionsTeamId($invite->organization_id);
                $membership = DB::table('organization_memberships')->where('organization_id', $invite->organization_id)->where('user_id', $user->id)->first();
                if ($invite->customer_id === null) {
                    abort_if($membership !== null && ! $membership->portal_only, 409);
                    $user->organizations()->syncWithoutDetaching([$invite->organization_id => ['portal_only' => false]]);
                    $user->assignRole($invite->role);
                } else {
                    $customer = Customer::where('organization_id', $invite->organization_id)->whereKey($invite->customer_id)->lockForUpdate()->firstOrFail();
                    $sites = json_decode($invite->site_ids, true, flags: JSON_THROW_ON_ERROR);
                    abort_unless(in_array($invite->role, Customer::PORTAL_ROLES, true), 409);
                    if (! in_array($invite->role, [Customer::ROLE, Customer::ADMINISTRATOR], true) && (! $sites || $customer->eligibleSites()->whereKey($sites)->count() !== count($sites))) {
                        throw ValidationException::withMessages(['invitation' => 'The site assignment has changed. Ask the administrator for a new invitation.']);
                    }
                    if ($membership === null) {
                        $user->organizations()->attach($invite->organization_id, ['portal_only' => true]);
                    }
                    DB::table('customer_users')->insert(['organization_id' => $invite->organization_id, 'customer_id' => $customer->id,
                        'user_id' => $user->id, 'role' => $invite->role, 'site_ids' => $invite->site_ids]);
                    $user->assignRole($invite->role);
                }
            } finally {
                $user->unsetRelation('roles')->unsetRelation('permissions');
                setPermissionsTeamId($previousTeam);
            }
            DB::table('organization_invitations')->where('id', $invite->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            DB::table('audit_events')->insert(['organization_id' => $invite->organization_id, 'user_id' => $user->id,
                'action' => 'invitation.accepted', 'occurred_at' => now(),
                'details' => json_encode(['invitation_id' => $invite->id, 'granted_role' => $invite->role, 'customer_id' => $invite->customer_id], JSON_THROW_ON_ERROR)]);
        });

        return to_route('dashboard');
    }
}
