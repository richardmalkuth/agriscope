<?php

use App\Models\Customer;
use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
    $this->seed(OrganizationSeeder::class);
    $this->org = Organization::whereName('Cloudbank Growers')->sole();
    $this->admin = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $this->admin->id]);
    $this->admin->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $this->admin->assignRole('Organization Administrator');
    $this->actingAs($this->admin)->put(route('organizations.activate', $this->org))->assertRedirect();
    $this->recipient = User::factory()->create();
    [$this->buyer, $this->other] = Customer::factory()->count(2)->for($this->org)->create();
    $this->grower = Grower::factory()->for($this->org)->create();
    foreach ([$this->buyer, $this->other] as $customer) {
        $customer->growers()->attach($this->grower, ['organization_id' => $this->org->id]);
    }
    [$this->farm, $this->second, $this->third] = OperationalSite::factory()->count(3)->for($this->org)->for($this->grower)->create();
});

test('portal access intersects customer publication, membership role, allowed sites and current grower assignment', function () {
    $buyer = [$this->org, $this->buyer];
    $other = [$this->org, $this->other];
    foreach ([[$buyer, $this->farm], [$buyer, $this->second], [$other, $this->third]] as [$target,$site]) {
        $this->put(route('customers.portal.publish', [...$target, $site]))->assertRedirect();
    }
    $data = ['role' => Customer::ROLE, 'email' => $this->recipient->email];
    $this->post(route('customers.portal.invite', $buyer), $data)->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('customers.portal.invite', $buyer), $data)->assertSessionHasErrors('email');
    $this->post(route('customers.portal.invite', $other), ['role' => Customer::ROLE, 'email' => $this->recipient->email])->assertSessionHasNoErrors();
    $invites = DB::table('organization_invitations')->pluck('id', 'customer_id');
    $accept = route('invitations.accept', $invites[$this->buyer->id]);
    $this->post($accept)->assertNotFound();
    $this->actingAs($this->recipient)->post($accept, ['role' => Customer::ROLE])->assertRedirect(route('dashboard'));
    $this->post($accept)->assertNotFound();
    $this->put(route('organizations.activate', $this->org))->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $p) => $p->has('portalCustomers', 1)->where('portalCustomers.0.id', $this->buyer->id)
        ->where('administration.canManageOwnAccess', false));
    $this->get(route('customers.portal.show', $other))->assertNotFound();
    $this->get(route('customers.show', $buyer))->assertForbidden();
    $this->put(route('customers.portal.publish', [...$buyer, $this->third]))->assertForbidden();
    $this->post(route('customers.portal.invite', $buyer), $data)->assertForbidden();
    $this->get(route('access-requests.index'))->assertForbidden();
    $this->get(route('access-requests.create', $this->org))->assertForbidden();
    $this->post(route('access-requests.store', $this->org), ['description' => 'Request more access'])->assertForbidden();
    $this->post(route('invitations.accept', $invites[$this->other->id]))->assertForbidden();
    $this->assertDatabaseHas('organization_invitations', ['id' => $invites[$this->other->id], 'accepted_at' => null]);
    $this->withSession(['active_organization_id' => null])->get(route('access-requests.index'))->assertForbidden();
    $this->put(route('organizations.activate', $this->org))->assertRedirect();
    DB::table('customer_users')->insert([
        'organization_id' => $this->org->id, 'customer_id' => $this->other->id, 'user_id' => $this->recipient->id,
        'role' => Customer::ROLE, 'site_ids' => '[]',
    ]);
    $this->get(route('customers.portal.show', $other))->assertInertia(fn (AssertableInertia $p) => $p->has('sites', 1)->where('sites.0.id', $this->third->id));
    $this->get(route('customers.portal.show', $buyer))->assertInertia(fn (AssertableInertia $p) => $p->has('sites', 2));
    $this->actingAs($this->admin)->delete(route('customers.portal.withdraw', [...$buyer, $this->farm]))->assertRedirect();
    $this->actingAs($this->recipient)->get(route('customers.portal.show', $buyer))->assertInertia(fn (AssertableInertia $p) => $p->has('sites', 1)->where('sites.0.id', $this->second->id));
    $this->actingAs($this->admin)->delete(route('customers.portal.remove-member', [...$buyer, $this->recipient]))->assertRedirect();
    $this->actingAs($this->recipient)->get(route('customers.portal.show', $buyer))->assertNotFound();
    $this->actingAs($this->admin)->delete(route('customers.growers.destroy', [...$other, $this->grower]))->assertRedirect();
    $this->actingAs($this->recipient)->get(route('customers.portal.show', $other))->assertInertia(fn (AssertableInertia $p) => $p->has('sites', 0));
});

test('customer invitations reject invalid scope and cannot be accepted after scope loss, revocation or expiry', function () {
    $buyer = [$this->org, $this->buyer];
    $url = route('customers.portal.invite', $buyer);
    $data = ['role' => Customer::ROLE, 'email' => $this->recipient->email];
    $this->post($url, array_merge($data, ['role' => 'Customer Viewer']))->assertSessionHasErrors('role');
    $this->post($url, ['role' => 'System Administrator', 'email' => $this->recipient->email])->assertSessionHasErrors('role');
    $foreign = OperationalSite::factory()->create();
    $this->post($url, $data + ['site_ids' => [$foreign->id]])->assertSessionHasErrors('site_ids');
    $this->put(route('customers.portal.publish', [...$buyer, $foreign]))->assertNotFound();
    $this->post(route('customers.portal.invite', [$foreign->organization_id, $this->buyer]), $data)->assertNotFound();
    $this->post($url, $data)->assertSessionHasNoErrors();
    $id = DB::table('organization_invitations')->sole()->id;
    $this->delete(route('customers.portal.revoke', [$this->org, $this->other, $id]))->assertNotFound();
    $this->delete(route('customers.growers.destroy', [...$buyer, $this->grower]))->assertRedirect();

    $this->actingAs($this->admin)->put(route('organizations.activate', $this->org));
    $this->delete(route('customers.portal.revoke', [...$buyer, $id]))->assertRedirect();
    $this->post($url, ['role' => Customer::ROLE, 'email' => $this->recipient->email])->assertSessionHasNoErrors();
    $this->actingAs($this->recipient)->post(route('invitations.accept', $id))->assertNotFound();
    $this->travel(8)->days();
    $this->post(route('invitations.accept', DB::table('organization_invitations')->max('id')))->assertNotFound();
    $this->assertDatabaseCount('customer_users', 0);
});
