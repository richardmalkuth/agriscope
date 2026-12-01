<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\OperationalSite;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class CustomerPortalAccess
{
    /** @param list<int> $siteIds */
    private function __construct(public Customer $customer, public string $role, private array $siteIds) {}

    public static function forUser(Customer $customer, User $user): self
    {
        $membership = DB::table('customer_users')->where('customer_id', $customer->id)->where('organization_id', $customer->organization_id)
            ->where('user_id', $user->id)->first();
        abort_unless($membership && in_array($membership->role, Customer::PORTAL_ROLES, true) && $user->hasRole($membership->role), 404);

        return new self($customer, $membership->role, json_decode($membership->site_ids, true, flags: JSON_THROW_ON_ERROR));
    }

    /** @return Builder<OperationalSite> */
    public function sites(): Builder
    {
        $sites = $this->customer->eligibleSites()->whereIn('id', DB::table('customer_site_publications')->select('operational_site_id')
            ->where('customer_id', $this->customer->id)->where('organization_id', $this->customer->organization_id)->whereColumn('customer_site_publications.grower_id', 'operational_sites.grower_id'));
        if ($this->role !== Customer::ADMINISTRATOR) {
            $sites->whereKey($this->siteIds);
        }

        return $sites;
    }

    public function canSubmitFeedback(): bool
    {
        return in_array($this->role, [Customer::ADMINISTRATOR, 'Customer Operational Site User'], true);
    }
}
