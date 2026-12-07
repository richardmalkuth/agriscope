<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RevokeCustomerMember
{
    public function handle(Customer $customer, int $userId): void
    {
        $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
        $memberships = DB::table('customer_users')->where('organization_id', $customer->organization_id)->where('user_id', $userId);
        $target = (clone $memberships)->where('customer_id', $customer->id);
        $membership = (clone $target)->first();
        abort_if($membership === null, 404);
        $target->delete();
        if (! (clone $memberships)->where('role', $membership->role)->exists()) {
            $user->removeRole($membership->role);
        }
        if (! $memberships->exists() && $user->roles()->doesntExist() && $user->permissions()->doesntExist()) {
            $user->organizations()->wherePivot('portal_only', true)->detach($customer->organization_id);
        }
    }
}
