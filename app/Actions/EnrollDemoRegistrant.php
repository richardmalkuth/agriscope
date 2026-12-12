<?php

namespace App\Actions;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EnrollDemoRegistrant
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            if (! $user->hasVerifiedEmail() || ! User::whereKey($user->id)->where('pending_demo_enrollment', true)->update(['pending_demo_enrollment' => false])) {
                return;
            }

            $organization = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
            $user->organizations()->syncWithoutDetaching([$organization->id]);
            $previousTeam = getPermissionsTeamId();
            try {
                setPermissionsTeamId($organization->id);
                $user->unsetRelation('roles')->assignRole(Organization::COORDINATOR_ROLE);
            } finally {
                setPermissionsTeamId($previousTeam);
                $user->unsetRelation('roles')->unsetRelation('permissions');
            }
            DB::table('audit_events')->insert([
                'organization_id' => $organization->id, 'user_id' => $user->id,
                'action' => 'demo.enrolled', 'occurred_at' => now(),
            ]);
        });
        $user->pending_demo_enrollment = false;
    }
}
