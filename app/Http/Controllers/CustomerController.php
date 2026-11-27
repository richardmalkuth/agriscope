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
            'customers' => $organization->customers()->orderBy('name')->orderBy('id')->simplePaginate(25, ['id', 'name']),
        ]);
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
        $customer = $organization->customers()->findOrFail($customerId);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'organization_id' => ['prohibited'],
            'customer_id' => ['prohibited'],
        ]);

        DB::transaction(function () use ($request, $organization, $customer, $data): void {
            $contact = $customer->contacts()->make(['name' => $data['name'], 'email' => $data['email']]);
            $contact->organization_id = $organization->id;
            $contact->save();
            DB::table('audit_events')->insert([
                'organization_id' => $organization->id, 'user_id' => $request->user()->id,
                'action' => 'customer_contact.created', 'occurred_at' => now(),
                'details' => json_encode(['customer_id' => $customer->id, 'contact_id' => $contact->id], JSON_THROW_ON_ERROR),
            ]);
        });

        return to_route('customers.show', [$organization->id, $customer->id]);
    }

    public function show(Request $request, int $organizationId, int $customerId): Response
    {
        $organization = $this->organization($request, $organizationId);
        $customer = $organization->customers()->findOrFail($customerId);

        return Inertia::render('customer', [
            'organization' => $organization->only('id', 'name'),
            'contacts' => $customer->contacts()->where('organization_id', $organization->id)
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'email']),
            'customer' => $customer->only('id', 'name', 'created_at'),
        ]);
    }
}
