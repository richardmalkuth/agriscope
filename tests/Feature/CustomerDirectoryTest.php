<?php

use App\Models\Customer;
use App\Models\Grower;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->seed(OrganizationSeeder::class);
    $this->daybreak = Organization::whereName('Daybreak Fruit Cooperative')->sole();
    $this->cloudbank = Organization::whereName('Cloudbank Growers')->sole();
    $this->member = User::factory()->create();
    $this->member->organizations()->attach([$this->daybreak->id, $this->cloudbank->id]);
    foreach ([$this->daybreak, $this->cloudbank] as $organization) {
        setPermissionsTeamId($organization->id);
        $this->member->unsetRelation('roles')->assignRole('Organization Administrator');
    }
    $this->actingAs($this->member)->put(route('organizations.activate', $this->daybreak))->assertRedirect();
});

test('customers belong to the selected organization across creates, directory pages and direct links', function () {
    $other = Customer::factory()->for($this->cloudbank)->create();
    $url = route('customers.store', $this->daybreak);
    $this->post($url, ['name' => ''])->assertSessionHasErrors('name');
    $this->post($url, ['name' => 'Cedar Fruit Traders', 'organization_id' => $this->cloudbank->id])->assertSessionHasErrors('organization_id');
    $response = $this->post($url, ['name' => 'Cedar Fruit Traders']);
    $customer = $this->daybreak->customers()->sole();
    $detail = route('customers.show', [$this->daybreak, $customer]);
    $response->assertRedirect($detail);
    $this->get($detail)->assertInertia(fn (AssertableInertia $page) => $page->component('customer')->where('customerDirectoryOrganizationId', $this->daybreak->id)->where('administration.canManageMembers', false)->where('administration.systemAccess', null)->where('customer.name', 'Cedar Fruit Traders'));
    $this->get(route('customers.index', $this->daybreak))->assertInertia(fn (AssertableInertia $page) => $page->has('customers.data', 1)->where('customers.data.0.id', $customer->id));
    $this->assertDatabaseHas('audit_events', ['organization_id' => $this->daybreak->id, 'user_id' => $this->member->id, 'action' => 'customer.created']);

    $this->put(route('organizations.activate', $this->cloudbank))->assertRedirect();
    $this->get(route('customers.index', $this->cloudbank))->assertInertia(fn (AssertableInertia $page) => $page->has('customers.data', 1)->where('customers.data.0.id', $other->id));
    $this->get($detail)->assertNotFound();
    $this->get(route('customers.show', [$this->cloudbank, $customer]))->assertNotFound();
    $this->post($url, ['name' => 'Wrong organization'])->assertNotFound();
    $this->assertDatabaseCount('customers', 2);
});

test('a viewer cannot browse or create customers even with a known customer ID', function () {
    $customer = Customer::factory()->for($this->daybreak)->create();
    $viewer = User::factory()->create();
    $viewer->organizations()->attach($this->daybreak);
    setPermissionsTeamId($this->daybreak->id);
    $viewer->assignRole('Encoder');
    $this->actingAs($viewer)->put(route('organizations.activate', $this->daybreak))->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('customerDirectoryOrganizationId', null)->where('administration.canManageMembers', false)->where('administration.systemAccess', null));
    $this->get(route('customers.index', $this->daybreak))->assertForbidden();
    $this->get(route('customers.show', [$this->daybreak, $customer]))->assertForbidden();
    $this->get(route('customers.create', $this->daybreak))->assertForbidden();
    $this->get(route('customers.edit', [$this->daybreak, $customer]))->assertForbidden();
    $this->patch(route('customers.update', [$this->daybreak, $customer]), ['name' => 'Forbidden change'])->assertForbidden();
    $this->post(route('customers.store', $this->daybreak), ['name' => 'Forbidden customer'])->assertForbidden();
    $this->post(route('customers.contacts.store', [$this->daybreak, $customer]), ['name' => 'River Vale', 'email' => 'river@example.test'])->assertForbidden();
    $grower = Grower::factory()->for($this->daybreak)->create();
    $this->post(route('customers.growers.store', [$this->daybreak, $customer]), ['grower_id' => $grower->id])->assertForbidden();
    $this->delete(route('customers.growers.destroy', [$this->daybreak, $customer, $grower]))->assertForbidden();
    $this->assertDatabaseCount('customer_contacts', 0);
    $this->assertDatabaseCount('customers', 1);
});

test('adding a contact records business details for one customer without creating portal access', function () {
    $customer = Customer::factory()->for($this->daybreak)->create();
    $sibling = Customer::factory()->for($this->daybreak)->create();
    $url = route('customers.contacts.store', [$this->daybreak, $customer]);
    $detail = route('customers.show', [$this->daybreak, $customer]);
    $data = ['name' => 'River Vale', 'email' => 'river@example.test'];

    $this->post($url, ['name' => '', 'email' => 'invalid'])->assertSessionHasErrors(['name', 'email']);
    $this->post($url, $data + ['customer_id' => $sibling->id, 'organization_id' => $this->cloudbank->id])
        ->assertSessionHasErrors(['customer_id', 'organization_id']);
    $this->post($url, $data)->assertRedirect($detail);
    $this->assertDatabaseHas('customer_contacts', $data + ['customer_id' => $customer->id, 'organization_id' => $this->daybreak->id]);
    $this->assertDatabaseHas('audit_events', ['organization_id' => $this->daybreak->id, 'user_id' => $this->member->id, 'action' => 'customer_contact.created']);
    $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    $this->assertDatabaseCount('organization_invitations', 0);
    $this->get($detail)->assertInertia(fn (AssertableInertia $page) => $page->has('contacts', 1)
        ->where('contacts.0.name', $data['name'])->where('contacts.0.email', $data['email']));
    $this->get(route('customers.show', [$this->daybreak, $sibling]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('contacts', 0));

    $this->put(route('organizations.activate', $this->cloudbank))->assertRedirect();
    foreach ([$this->daybreak, $this->cloudbank] as $org) {
        $this->get(route('customers.show', [$org, $customer]))->assertNotFound();
        $this->post(route('customers.contacts.store', [$org, $customer]), $data)->assertNotFound();
    }
    $this->assertDatabaseCount('customer_contacts', 1);
});

test('customers can share growers and audit history records only assignment changes', function () {
    [$first, $second] = Customer::factory()->count(2)->for($this->daybreak)->create();
    [$shared, $other] = Grower::factory()->count(2)->for($this->daybreak)->create();
    foreach ([[$first, $shared], [$first, $other], [$second, $shared], [$first, $shared]] as [$customer, $grower]) {
        $this->post(route('customers.growers.store', [$this->daybreak, $customer]), ['grower_id' => $grower->id])
            ->assertRedirect(route('customers.show', [$this->daybreak, $customer]));
    }

    $remove = route('customers.growers.destroy', [$this->daybreak, $first, $shared]);
    $this->delete($remove)->assertRedirect();
    $this->delete($remove)->assertRedirect();
    $this->assertDatabaseCount('customer_grower', 2);
    $this->assertDatabaseHas('customer_grower', ['customer_id' => $second->id, 'grower_id' => $shared->id]);
    $this->get(route('customers.show', [$this->daybreak, $first]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('growers', fn ($rows) => collect($rows)->pluck('assigned', 'id')->all() == [$shared->id => false, $other->id => true]));
    $history = DB::table('audit_events')->where('organization_id', $this->daybreak->id)->where('user_id', $this->member->id);
    expect((clone $history)->where('action', 'customer_grower.assigned')->count())->toBe(3);
    $removed = $history->where('action', 'customer_grower.removed')->sole();
    expect(json_decode($removed->details, true))->toBe(['customer_id' => $first->id, 'grower_id' => $shared->id]);
});

test('assignment options and mutations stay within the active organization', function () {
    $customer = Customer::factory()->for($this->daybreak)->create();
    $foreignCustomer = Customer::factory()->for($this->cloudbank)->create();
    $foreignGrower = Grower::factory()->for($this->cloudbank)->create();
    $localGrower = Grower::factory()->for($this->daybreak)->create();
    $this->get(route('customers.show', [$this->daybreak, $customer]))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('growers', 1)->where('growers.0.id', $localGrower->id));
    foreach ([[$this->daybreak, $customer, $foreignGrower], [$this->daybreak, $foreignCustomer, $localGrower], [$this->cloudbank, $foreignCustomer, $foreignGrower]] as [$organization, $target, $grower]) {
        $this->post(route('customers.growers.store', [$organization, $target]), ['grower_id' => $grower->id])->assertNotFound();
        $this->delete(route('customers.growers.destroy', [$organization, $target, $grower]))->assertNotFound();
    }
    $this->assertDatabaseCount('customer_grower', 0);
});

test('customer create and edit pages use the active organization and edits are audited', function () {
    $customer = Customer::factory()->for($this->daybreak)->create();
    $foreign = Customer::factory()->for($this->cloudbank)->create();
    $this->get(route('customers.create', $this->daybreak))->assertInertia(fn (AssertableInertia $page) => $page->component('customer-form')->where('customer', null));
    $this->get(route('customers.edit', [$this->daybreak, $customer]))->assertInertia(fn (AssertableInertia $page) => $page->where('customer.id', $customer->id));
    $this->get(route('customers.edit', [$this->daybreak, $foreign]))->assertNotFound();
    $this->patch(route('customers.update', [$this->daybreak, $foreign]), ['name' => 'Wrong customer'])->assertNotFound();
    $url = route('customers.update', [$this->daybreak, $customer]);
    $this->patch($url, ['name' => ''])->assertSessionHasErrors('name');
    $this->patch($url, ['name' => 'New Orchard Buyers'])->assertRedirect(route('customers.show', [$this->daybreak, $customer]));
    expect($customer->refresh()->name)->toBe('New Orchard Buyers');
    $this->assertDatabaseHas('audit_events', ['organization_id' => $this->daybreak->id, 'action' => 'customer.updated', 'user_id' => $this->member->id]);
});
