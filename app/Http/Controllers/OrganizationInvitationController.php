<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrganizationInvitationController extends Controller
{
    public function accept(Request $request, int $invitationId): RedirectResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($user, $invitationId): void {
            $invite = DB::table('organization_invitations')->where('id', $invitationId)
                ->where('email', $user->email)->whereNull('accepted_at')->whereNull('revoked_at')
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_if($invite === null, 404);
            abort_if($user->organizations()->whereKey($invite->organization_id)->exists(), 409);
            $previousTeam = getPermissionsTeamId();
            try {
                setPermissionsTeamId($invite->organization_id);
                $user->organizations()->attach($invite->organization_id);
                $user->unsetRelation('roles')->assignRole($invite->role);
            } finally {
                $user->unsetRelation('roles')->unsetRelation('permissions');
                setPermissionsTeamId($previousTeam);
            }
            DB::table('organization_invitations')->where('id', $invite->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            DB::table('audit_events')->insert(['organization_id' => $invite->organization_id, 'user_id' => $user->id,
                'action' => 'invitation.accepted', 'occurred_at' => now(),
                'details' => json_encode(['invitation_id' => $invite->id, 'granted_role' => $invite->role], JSON_THROW_ON_ERROR)]);
        });

        return to_route('dashboard');
    }
}
