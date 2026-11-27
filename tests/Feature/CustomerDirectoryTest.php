<?php

use App\Models\Customer;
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
    $this->get($detail)->assertInertia(fn (AssertableInertia $page) => $page->component('customer')->where('customer.name', 'Cedar Fruit Traders'));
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
    $viewer->assignRole('Viewer');
    $this->actingAs($viewer)->put(route('organizations.activate', $this->daybreak))->assertRedirect();
    $this->get(route('customers.index', $this->daybreak))->assertForbidden();
    $this->get(route('customers.show', [$this->daybreak, $customer]))->assertForbidden();
    $this->post(route('customers.store', $this->daybreak), ['name' => 'Forbidden customer'])->assertForbidden();
    $this->assertDatabaseCount('customers', 1);
});
