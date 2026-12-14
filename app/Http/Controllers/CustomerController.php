<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    private function organization(Request $request, int $organizationId): Organization
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->getKey() === $organizationId, 404);
        Gate::authorize('manageCustomers', $organization);

        return $organization;
    }

    public function index(Request $request, int $organizationId): Response
    {
        $organization = $this->organization($request, $organizationId);

        return Inertia::render('customers', [
            'organization' => $organization->only('id', 'name'),
            'customers' => $organization->customers()->withTrashed()->with('growers:id,name,code')->orderBy('name')->orderBy('id')->simplePaginate(25, ['id', 'name', 'archived_at']),
        ]);
    }

    public function create(Request $request, int $organizationId): Response
    {
        return Inertia::render('customer-form', ['organization' => $this->organization($request, $organizationId)->only('id', 'name'), 'customer' => null]);
    }

    public function edit(Request $request, int $organizationId, int $customerId): Response
    {
        $organization = $this->organization($request, $organizationId);

        return Inertia::render('customer-form', ['organization' => $organization->only('id', 'name'),
            'customer' => $organization->customers()->findOrFail($customerId, ['id', 'name'])]);
    }

    public function update(Request $request, int $organizationId, int $customerId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        DB::transaction(function () use ($request, $organization, $customerId): void {
            $customer = $organization->customers()->lockForUpdate()->findOrFail($customerId);
            $customer->fill($request->validate(['name' => ['required', 'string', 'max:255'], 'organization_id' => ['prohibited']]));
            if ($customer->isDirty()) {
                $customer->save();
                DB::table('audit_events')->insert(['organization_id' => $organization->id, 'user_id' => $request->user()->id,
                    'action' => 'customer.updated', 'occurred_at' => now(),
                    'details' => json_encode(['customer_id' => $customerId], JSON_THROW_ON_ERROR)]);
            }
        });

        return to_route('customers.show', [$organizationId, $customerId]);
    }

    public function store(Request $request, int $organizationId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'organization_id' => ['prohibited']]);
        $customer = DB::transaction(function () use ($organization, $request, $data): Customer {
            $customer = $organization->customers()->create(['name' => $data['name']]);
            DB::table('audit_events')->insert([
                'organization_id' => $organization->id, 'user_id' => $request->user()->id,
                'action' => 'customer.created', 'occurred_at' => now(),
                'details' => json_encode(['customer_id' => $customer->id], JSON_THROW_ON_ERROR),
            ]);

            return $customer;
        });

        return to_route('customers.show', [$organization->id, $customer->id]);
    }

    public function storeContact(Request $request, int $organizationId, int $customerId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'organization_id' => ['prohibited'],
            'customer_id' => ['prohibited'],
        ]);

        DB::transaction(function () use ($request, $organization, $customerId, $data): void {
            $customer = $organization->customers()->lockForUpdate()->findOrFail($customerId);
            $contact = $customer->contacts()->make(['name' => $data['name'], 'email' => $data['email']]);
            $contact->organization_id = $organization->id;
            $contact->save();
            DB::table('audit_events')->insert([
                'organization_id' => $organization->id, 'user_id' => $request->user()->id,
                'action' => 'customer_contact.created', 'occurred_at' => now(),
                'details' => json_encode(['customer_id' => $customer->id, 'contact_id' => $contact->id], JSON_THROW_ON_ERROR),
            ]);
        });

        return to_route('customers.show', [$organization->id, $customerId]);
    }

    public function assignGrower(Request $request, int $organizationId, int $customerId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $data = $request->validate(['grower_id' => ['required', 'integer', 'min:1']]);

        return $this->updateGrowerAssignment($request, $organization, $customerId, (int) $data['grower_id'], true);
    }

    public function removeGrower(Request $request, int $organizationId, int $customerId, int $growerId): RedirectResponse
    {
        return $this->updateGrowerAssignment($request, $this->organization($request, $organizationId), $customerId, $growerId, false);
    }

    private function updateGrowerAssignment(Request $request, Organization $organization, int $customerId, int $growerId, bool $assign): RedirectResponse
    {
        DB::transaction(function () use ($request, $organization, $customerId, $growerId, $assign): void {
            $customer = $organization->customers()->lockForUpdate()->findOrFail($customerId);
            $grower = $organization->growers()->sharedLock()->findOrFail($growerId);
            $assignment = $customer->growers()->withPivotValue('organization_id', $organization->id);

            $changed = $assign
                ? $assignment->syncWithoutDetaching([$grower->id])['attached'] !== []
                : $assignment->detach($grower->id) > 0;

            if ($changed) {
                DB::table('audit_events')->insert([
                    'organization_id' => $organization->id,
                    'user_id' => $request->user()->id,
                    'action' => $assign ? 'customer_grower.assigned' : 'customer_grower.removed',
                    'occurred_at' => now(),
                    'details' => json_encode(['customer_id' => $customerId, 'grower_id' => $growerId], JSON_THROW_ON_ERROR),
                ]);
            }
        });

        return to_route('customers.show', [$organization->id, $customerId]);
    }

    public function show(Request $request, int $organizationId, int $customerId): Response
    {
        $organization = $this->organization($request, $organizationId);
        $customer = $organization->customers()->findOrFail($customerId);

        $canManageMembers = Gate::allows('reviewAccess', $organization);

        return Inertia::render('customer', [
            'organization' => $organization->only('id', 'name'),
            'growers' => $organization->growers()->select(['id', 'name', 'code'])
                ->withExists(['customers as assigned' => fn ($query) => $query->whereKey($customerId)])
                ->orderBy('name')->orderBy('code')->get(),
            'canManageMembers' => $canManageMembers,
            'portalSites' => $customer->eligibleSites()->with('type:id,name', 'grower:id,name')->orderBy('name')->orderBy('id')
                ->get(['id', 'name', 'code', 'operational_site_type_id', 'grower_id']),
            'publishedSites' => DB::table('customer_site_publications')->where('customer_id', $customerId)->pluck('operational_site_id'),
            'portalMembers' => ! $canManageMembers ? [] : DB::table('customer_users as m')->join('users as u', 'u.id', '=', 'm.user_id')
                ->where('m.customer_id', $customerId)->orderBy('u.name')->get(['u.id', 'u.name', 'u.email', 'm.role', 'm.site_ids'])
                ->map(fn (object $member): array => [...(array) $member, 'site_ids' => json_decode($member->site_ids, true, flags: JSON_THROW_ON_ERROR)]),
            'portalInvitations' => ! $canManageMembers ? [] : DB::table('organization_invitations')->where('customer_id', $customerId)
                ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('id')->get(['id', 'email', 'role']),
            'contacts' => $customer->contacts()->where('organization_id', $organization->id)
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'email']),
            'customer' => $customer->only('id', 'name', 'created_at'),
        ]);
    }
}
