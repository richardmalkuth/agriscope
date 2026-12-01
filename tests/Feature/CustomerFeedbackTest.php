<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Customer;
use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['customer-feedback']]);
    $this->staff = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $this->staff);
    $grower = Grower::factory()->for($this->org)->create();
    [$this->site,$this->otherSite] = OperationalSite::factory()->count(2)->for($this->org)->for($grower)->create();
    [$this->customer,$this->other] = Customer::factory()->count(2)->for($this->org)->create();
    foreach ([$this->customer, $this->other] as $customer) {
        $customer->growers()->attach($grower, ['organization_id' => $this->org->id]);
        foreach ([$this->site, $this->otherSite] as $site) {
            DB::table('customer_site_publications')->insert(['customer_id' => $customer->id, 'organization_id' => $this->org->id, 'grower_id' => $grower->id, 'operational_site_id' => $site->id]);
        }
    }
    $this->member = User::factory()->create();
    $this->member->organizations()->attach($this->org, ['portal_only' => true]);
    setPermissionsTeamId($this->org->id);
    foreach ([[$this->customer, 'Customer Operational Site User'], [$this->other, 'Customer Viewer']] as [$customer,$role]) {
        $this->member->assignRole($role);
        DB::table('customer_users')->insert(['customer_id' => $customer->id, 'organization_id' => $this->org->id, 'user_id' => $this->member->id, 'role' => $role, 'site_ids' => json_encode([$this->site->id])]);
    }
    $this->actingAs($this->member)->put(route('organizations.activate', $this->org));
    $this->portal = [$this->org, $this->customer];
    $this->payload = ['operational_site_id' => $this->site->id, 'description' => 'Two cartons arrived bruised.'];
});

test('a customer submits a delivery issue and reads one audited staff response with production disabled', function () {
    $this->get(route('production.history', $this->org))->assertForbidden();
    $this->get(route('customers.portal.show', $this->portal))->assertInertia(fn (AssertableInertia $p) => $p->where('feedbackContext.customerId', $this->customer->id));
    $this->get(route('portal-feedback.create', $this->portal))->assertInertia(fn (AssertableInertia $p) => $p->has('sites', 1)->where('sites.0.id', $this->site->id));
    $this->post(route('portal-feedback.store', $this->portal), ['description' => '', 'operational_site_id' => null])->assertSessionHasErrors(['description', 'operational_site_id']);
    $this->post(route('portal-feedback.store', $this->portal), $this->payload + ['customer_id' => $this->other->id, 'response' => 'injected'])->assertSessionHasNoErrors();
    $record = DB::table('customer_feedback')->sole();
    expect($record->customer_id)->toBe($this->customer->id)->and($record->response)->toBeNull();
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $this->get(route('staff-feedback.index', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 1));
    $staff = [$this->org, $record->id];
    $this->get(route('staff-feedback.show', $staff))->assertInertia(fn (AssertableInertia $p) => $p->where('canRespond', true));
    $reply = route('staff-feedback.respond', $staff);
    $this->post($reply, ['response' => ''])->assertSessionHasErrors('response');
    $this->post($reply, ['response' => 'We will replace the cartons.'])->assertRedirect(route('staff-feedback.show', $staff));
    $this->post($reply, ['response' => 'Overwrite'])->assertSessionHasErrors('response');
    $this->actingAs($this->member)->put(route('organizations.activate', $this->org));
    $this->get(route('portal-feedback.show', [...$this->portal, $record->id]))->assertInertia(fn (AssertableInertia $p) => $p->where('record.response', 'We will replace the cartons.')->missing('record.responded_by')->where('canRespond', false));
    expect(DB::table('audit_events')->where('action', 'customer_feedback.responded')->count())->toBe(1);
});

test('feedback stays inside the customer, published site and current role even for customers sharing a grower', function () {
    $this->post(route('portal-feedback.store', $this->portal), $this->payload)->assertSessionHasNoErrors();
    $id = DB::table('customer_feedback')->sole()->id;
    $other = [$this->org, $this->other];
    $this->get(route('portal-feedback.index', $other))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0)->where('canSubmit', false));
    $this->get(route('portal-feedback.show', [...$other, $id]))->assertNotFound();
    $this->post(route('portal-feedback.store', $other), $this->payload)->assertForbidden();
    $this->post(route('portal-feedback.store', $this->portal), array_replace($this->payload, ['operational_site_id' => $this->otherSite->id]))->assertNotFound();
    $this->get(route('staff-feedback.index', $this->org))->assertForbidden();
    $this->post(route('staff-feedback.respond', [$this->org, $id]), ['response' => 'Denied'])->assertForbidden();
    DB::table('customer_site_publications')->where('customer_id', $this->customer->id)->delete();
    $this->get(route('portal-feedback.show', [...$this->portal, $id]))->assertNotFound();
    $this->get(route('portal-feedback.index', $this->portal))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0));
    $this->post(route('portal-feedback.store', $this->portal), $this->payload)->assertNotFound();
});

test('direct feedback requests revalidate tenant and workflow on reads and writes', function () {
    $this->post(route('portal-feedback.store', $this->portal), $this->payload);
    $id = DB::table('customer_feedback')->sole()->id;
    $foreign = Organization::factory()->create(['enabled_workflows' => ['customer-feedback']]);
    $this->get(route('portal-feedback.show', [$foreign, $this->customer, $id]))->assertNotFound();
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->get(route('portal-feedback.index', $this->portal))->assertForbidden();
    $this->post(route('portal-feedback.store', $this->portal), $this->payload)->assertForbidden();
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $this->get(route('staff-feedback.show', [$this->org, $id]))->assertForbidden();
    $this->post(route('staff-feedback.respond', [$this->org, $id]), ['response' => 'Denied'])->assertForbidden();
    app(ConfigureOrganizationRoles::class)->handle($foreign, $this->staff);
    $this->put(route('organizations.activate', $foreign));
    $this->get(route('staff-feedback.index', $foreign))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0));
    $this->get(route('staff-feedback.show', [$foreign, $id]))->assertNotFound();
    $this->post(route('staff-feedback.respond', [$foreign, $id]), ['response' => 'Denied'])->assertNotFound();
});
