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
            $role = $user->demo_role ?? 'Encoder';
            abort_unless(in_array($role, Organization::PUBLIC_ROLES, true), 422);
            $portalOnly = $role === 'Customer';
            $user->organizations()->syncWithoutDetaching([$organization->id => ['portal_only' => $portalOnly]]);
            if ($portalOnly) {
                $customer = $organization->customers()->inRandomOrder()->sharedLock()->first();
                abort_if($customer === null, 503, 'No demo customer is available. Please try again later.');
                DB::table('customer_users')->insert([
                    'organization_id' => $organization->id, 'customer_id' => $customer->id,
                    'user_id' => $user->id, 'role' => $role, 'site_ids' => '[]',
                ]);
            }
            $previousTeam = getPermissionsTeamId();
            try {
                setPermissionsTeamId($organization->id);
                $user->unsetRelation('roles')->assignRole($role);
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
