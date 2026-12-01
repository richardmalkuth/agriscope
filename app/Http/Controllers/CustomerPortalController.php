<?php

namespace App\Http\Controllers;

use App\Actions\CustomerPortalAccess;
use App\Models\Customer;
use App\Models\HelpArticleVersion;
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

class CustomerPortalController extends Controller
{
    private function customer(Request $request, int $organizationId, int $customerId, bool $manage): Customer
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === $organizationId, 404);
        if ($manage) {
            Gate::authorize('manageCustomers', $organization);
        }

        return $organization->customers()->findOrFail($customerId);
    }

    public function invite(Request $request, int $organizationId, int $customerId): RedirectResponse
    {
        $customer = $this->customer($request, $organizationId, $customerId, true);
        $data = $request->validate([
            'role' => ['required', 'string', Rule::in(Customer::PORTAL_ROLES)],
            'email' => ['required', 'email', 'max:255'],
            'site_ids' => ['prohibited_if:role,'.Customer::ADMINISTRATOR, 'required_unless:role,'.Customer::ADMINISTRATOR, 'array', 'list'],
            'site_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        DB::transaction(function () use ($request, $customer, $data): void {
            Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $sites = array_map('intval', $data['site_ids'] ?? []);
            if ($customer->eligibleSites()->whereKey($sites)->count() !== count($sites)) {
                throw ValidationException::withMessages(['site_ids' => 'Choose sites belonging to this customer’s assigned growers.']);
            }
            $pending = DB::table('organization_invitations')->where('customer_id', $customer->id)->where('email', $data['email'])
                ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
            $member = DB::table('customer_users')->join('users', 'users.id', '=', 'customer_users.user_id')
                ->where('customer_id', $customer->id)->where('users.email', $data['email'])->exists();
            if ($pending || $member) {
                throw ValidationException::withMessages(['email' => 'This address already has access or a pending invitation for this customer.']);
            }
            $id = DB::table('organization_invitations')->insertGetId([
                'organization_id' => $customer->organization_id, 'customer_id' => $customer->id,
                'email' => $data['email'], 'role' => $data['role'], 'site_ids' => json_encode($sites, JSON_THROW_ON_ERROR),
                'invited_by' => $request->user()->id, 'expires_at' => now()->addWeek(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($request, $customer, 'customer_invitation.issued', ['invitation_id' => $id, 'granted_role' => $data['role'], 'site_ids' => $sites]);
            Notification::route('mail', $data['email'])->notify(new OrganizationInvitationIssued($customer->organization->name));
        });

        return to_route('customers.show', [$organizationId, $customerId]);
    }

    public function revoke(Request $request, int $organizationId, int $customerId, int $invitationId): RedirectResponse
    {
        $customer = $this->customer($request, $organizationId, $customerId, true);
        DB::transaction(function () use ($request, $customer, $invitationId): void {
            $updated = DB::table('organization_invitations')->where('customer_id', $customer->id)->where('id', $invitationId)
                ->whereNull('revoked_at')->whereNull('accepted_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            abort_unless($updated === 1, 404);
            $this->audit($request, $customer, 'customer_invitation.revoked', ['invitation_id' => $invitationId]);
        });

        return to_route('customers.show', [$organizationId, $customerId]);
    }

    public function removeMember(Request $request, int $organizationId, int $customerId, int $userId): RedirectResponse
    {
        $customer = $this->customer($request, $organizationId, $customerId, true);
        DB::transaction(function () use ($request, $customer, $userId): void {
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
            $this->audit($request, $customer, 'customer_member.removed', ['user_id' => $userId]);
        });

        return to_route('customers.show', [$organizationId, $customerId]);
    }

    public function publish(Request $request, int $organizationId, int $customerId, int $siteId): RedirectResponse
    {
        return $this->setPublication($request, $this->customer($request, $organizationId, $customerId, true), $siteId, true);
    }

    public function withdraw(Request $request, int $organizationId, int $customerId, int $siteId): RedirectResponse
    {
        return $this->setPublication($request, $this->customer($request, $organizationId, $customerId, true), $siteId, false);
    }

    private function setPublication(Request $request, Customer $customer, int $siteId, bool $publish): RedirectResponse
    {
        DB::transaction(function () use ($request, $customer, $siteId, $publish): void {
            Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $site = $customer->eligibleSites()->findOrFail($siteId);
            $key = ['organization_id' => $customer->organization_id, 'customer_id' => $customer->id, 'operational_site_id' => $siteId, 'grower_id' => $site->grower_id];
            $publications = DB::table('customer_site_publications');
            $changed = $publish ? $publications->insertOrIgnore($key) : $publications->where($key)->delete();
            if ($changed) {
                $this->audit($request, $customer, $publish ? 'customer_site.published' : 'customer_site.withdrawn', ['operational_site_id' => $siteId]);
            }
        });

        return to_route('customers.show', [$customer->organization_id, $customer->id]);
    }

    public function show(Request $request, int $organizationId, int $customerId): Response
    {
        $customer = $this->customer($request, $organizationId, $customerId, false);
        $access = CustomerPortalAccess::forUser($customer, $request->user());

        return Inertia::render('customer-portal', [
            'customer' => $customer->name, 'role' => $access->role,
            'helpContext' => array_intersect(['inspection', 'customer-feedback'], $customer->organization->enabled_workflows) && HelpArticleVersion::published(HelpArticleVersion::CUSTOMER_GUIDE, 'customer')->exists() ? ['organizationId' => $organizationId, 'customerId' => $customerId] : null,
            'taskContext' => in_array('inspection', $customer->organization->enabled_workflows, true) ? ['organizationId' => $organizationId, 'customerId' => $customerId] : null,
            'feedbackContext' => in_array('customer-feedback', $customer->organization->enabled_workflows, true) ? ['organizationId' => $organizationId, 'customerId' => $customerId] : null,
            'sites' => $access->sites()->orderBy('name')->orderBy('id')->get(['id', 'name', 'code']),
        ]);
    }

    /** @param array<string, mixed> $details */
    private function audit(Request $request, Customer $customer, string $action, array $details): void
    {
        DB::table('audit_events')->insert(['organization_id' => $customer->organization_id, 'user_id' => $request->user()->id,
            'action' => $action, 'occurred_at' => now(), 'details' => json_encode(['customer_id' => $customer->id] + $details, JSON_THROW_ON_ERROR)]);
    }
}
