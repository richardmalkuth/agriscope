<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Customer;
use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['production', 'inspection']]);
    $this->admin = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $this->admin->id]);
    app(ConfigureOrganizationRoles::class)->handle($this->org, $this->admin);
    $this->actingAs($this->admin)->put(route('organizations.activate', $this->org));
});

test('site archive preserves production reporting and requires explicit grower and site restoration', function () {
    $farm = OperationalSite::factory()->for($this->org)->create();
    $grower = $farm->grower;
    $siteUrl = route('directory.archive', [$this->org, 'operational-sites', $farm]);
    $growerUrl = route('directory.archive', [$this->org, 'growers', $grower]);
    $spec = ProductSpecification::factory()->for($this->org)->create();
    $selection = ['farm_id' => $farm->id, 'year' => 2026, 'week' => 7];
    DB::table('weekly_production_records')->insert(['organization_id' => $this->org->id, 'farm_id' => $farm->id, 'iso_year' => 2026, 'iso_week' => 7,
        'commodity_id' => DB::table('commodities')->where('code', 'banana')->soleValue('id'), 'product_specification_id' => $spec->id, 'grade' => $spec->grade, 'produced_boxes' => 75]);
    $this->put($growerUrl, ['archived' => true])->assertSessionHasErrors('archived');
    $this->put($siteUrl, ['archived' => true])->assertSessionHasNoErrors();
    $this->put($siteUrl, ['archived' => true])->assertSessionHasNoErrors();
    expect(DB::table('audit_events')->where('action', 'operational_site.archived')->count())->toBe(1);
    $this->get(route('production.report.show', ['organizationId' => $this->org->id] + $selection))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('report.total', '75'));
    $this->post(route('production.entry.preview', $this->org), $selection + ['boxes' => [$spec->id => '76']])->assertSessionHasErrors('farm_id');
    $this->put($growerUrl, ['archived' => true])->assertSessionHasNoErrors();
    $this->get(route('operational-sites.index', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->where('sites.data.0.grower.name', $grower->name)->whereNot('sites.data.0.archived_at', null));
    $this->put($siteUrl, ['archived' => false])->assertSessionHasErrors('archived');
    $this->put($growerUrl, ['archived' => false])->assertSessionHasNoErrors();
    expect(OperationalSite::find($farm->id))->toBeNull();
    $this->put($siteUrl, ['archived' => false])->assertSessionHasNoErrors();
    expect(OperationalSite::findOrFail($farm->id)->code)->toBe($farm->code);
    $this->assertDatabaseHas('audit_events', ['action' => 'operational_site.restored', 'user_id' => $this->admin->id]);
});

test('archiving one customer revokes invitations publications and access permanently while preserving other customer memberships', function () {
    Notification::fake();
    [$customer,$other] = Customer::factory()->count(2)->for($this->org)->create();
    $site = OperationalSite::factory()->for($this->org)->create();
    $customer->growers()->attach($site->grower_id, ['organization_id' => $this->org->id]);
    $this->put(route('customers.portal.publish', [$this->org, $customer, $site]))->assertSessionHasNoErrors();
    $member = User::factory()->create();
    $this->post(route('customers.portal.invite', [$this->org, $customer]), ['role' => Customer::ROLE, 'email' => $member->email])->assertSessionHasNoErrors();
    $id = DB::table('organization_invitations')->where('customer_id', $customer->id)->soleValue('id');
    $this->actingAs($member)->post(route('invitations.accept', $id))->assertSessionHasNoErrors();
    DB::table('customer_users')->insert([
        'organization_id' => $this->org->id, 'customer_id' => $other->id, 'user_id' => $member->id,
        'role' => Customer::ROLE, 'site_ids' => '[]',
    ]);
    $this->actingAs($this->admin)->put(route('organizations.activate', $this->org))->assertRedirect();
    $this->post(route('customers.portal.invite', [$this->org, $customer]), ['role' => Customer::ROLE, 'email' => 'pending@example.test'])->assertSessionHasNoErrors();
    $url = route('directory.archive', [$this->org, 'customers', $customer]);
    $this->put($url, ['archived' => true])->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('customer_site_publications', ['customer_id' => $customer->id]);
    $this->assertDatabaseMissing('customer_users', ['customer_id' => $customer->id]);
    $this->assertDatabaseMissing('organization_invitations', ['email' => 'pending@example.test', 'revoked_at' => null]);
    $this->actingAs($member)->get(route('customers.portal.show', [$this->org, $customer]))->assertNotFound();
    $this->actingAs($this->admin)->put($url, ['archived' => false])->assertSessionHasNoErrors();
    $this->actingAs($member)->get(route('customers.portal.show', [$this->org, $customer]))->assertNotFound();
    $this->get(route('customers.portal.show', [$this->org, $other]))->assertOk();
});

test('archive and restore enforce directory permission and active organization scope', function (string $directory, string $model) {
    $foreign = $model::factory()->create();
    $local = $model::factory()->for($this->org)->create();
    $viewer = User::factory()->create();
    $viewer->organizations()->attach($this->org);
    foreach ([true, false] as $archived) {
        $this->actingAs($this->admin)->put(route('directory.archive', [$this->org, $directory, $foreign]), compact('archived'))->assertNotFound();
        $this->put(route('directory.archive', [$foreign->organization_id, $directory, $foreign]), compact('archived'))->assertNotFound();
        $this->actingAs($viewer)->put(route('directory.archive', [$this->org, $directory, $local]), compact('archived'))->assertForbidden();
    }
})->with([['customers', Customer::class], ['growers', Grower::class], ['operational-sites', OperationalSite::class]]);
