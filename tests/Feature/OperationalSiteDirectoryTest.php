<?php

use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\OperationalSiteType;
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
});

test('administrators create classified sites only in the active organization', function () {
    foreach ([$this->daybreak, $this->cloudbank] as $organization) {
        setPermissionsTeamId($organization->id);
        $this->member->unsetRelation('roles')->assignRole('Organization Administrator');
    }
    $this->actingAs($this->member)->put(route('organizations.activate', $this->daybreak))->assertRedirect();
    $other = OperationalSite::factory()->for($this->cloudbank)->create();
    $url = route('operational-sites.store', $this->daybreak);
    $grower = Grower::factory()->for($this->daybreak)->create();
    $farm = ['grower_id' => $grower->id, 'code' => '034-1', 'name' => 'Cedar Grove Farm', 'operational_site_type_id' => OperationalSiteType::whereName('Farm')->sole()->id];
    $this->post($url, ['name' => '', 'operational_site_type_id' => -1])->assertSessionHasErrors(['name', 'operational_site_type_id']);
    $this->post($url, $farm + ['organization_id' => $this->cloudbank->id])->assertSessionHasErrors('organization_id');
    $response = $this->post($url, $farm);
    $site = $this->daybreak->operationalSites()->sole();
    $detail = route('operational-sites.show', [$this->daybreak, $site]);
    $response->assertRedirect($detail);
    $this->get($detail)->assertInertia(fn (AssertableInertia $page) => $page->component('operational-site')
        ->where('site.name', $farm['name'])->where('site.type.name', 'Farm'));
    $this->post($url, ['name' => 'Cedar Packing', 'grower_id' => $grower->id, 'code' => 'PACK-01', 'operational_site_type_id' => OperationalSiteType::whereName('Packing Facility')->sole()->id])->assertRedirect();
    $this->get(route('operational-sites.index', $this->daybreak))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('sites.data', 2)->where('sites.data.0.type.name', 'Farm')->where('sites.data.1.type.name', 'Packing Facility'));
    $this->assertDatabaseHas('audit_events', ['organization_id' => $this->daybreak->id, 'user_id' => $this->member->id, 'action' => 'operational_site.created']);

    $this->put(route('organizations.activate', $this->cloudbank))->assertRedirect();
    $this->get(route('operational-sites.index', $this->cloudbank))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('sites.data', 1)->where('sites.data.0.id', $other->id));
    $this->get($detail)->assertNotFound();
    $this->get(route('operational-sites.show', [$this->cloudbank, $site]))->assertNotFound();
    $this->post($url, $farm)->assertNotFound();
    $this->assertDatabaseCount('operational_sites', 3);
});

test('a viewer cannot manage operational sites through the menu or by direct request', function () {
    setPermissionsTeamId($this->daybreak->id);
    $this->member->assignRole('Encoder');
    $site = OperationalSite::factory()->for($this->daybreak)->create();
    $this->actingAs($this->member)->put(route('organizations.activate', $this->daybreak))->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('administration.canManageOperationalSites', false));
    $this->get(route('operational-sites.index', $this->daybreak))->assertForbidden();
    $this->get(route('operational-sites.show', [$this->daybreak, $site]))->assertForbidden();
    $this->post(route('operational-sites.store', $this->daybreak), ['name' => 'Unauthorized farm', 'operational_site_type_id' => $site->operational_site_type_id])->assertForbidden();
    $this->patch(route('operational-sites.update', [$this->daybreak, $site]), ['name' => 'Changed'])->assertForbidden();
    $this->patch(route('operational-sites.growers.update', [$this->daybreak, $site->grower]), ['name' => 'Changed'])->assertForbidden();
    $this->assertDatabaseCount('operational_sites', 1);
});

test('a facility can serve farms from multiple growers within its organization', function () {
    setPermissionsTeamId($this->daybreak->id);
    $this->member->assignRole('Organization Administrator');
    $this->actingAs($this->member)->put(route('organizations.activate', $this->daybreak));
    $growers = route('operational-sites.growers.store', $this->daybreak);
    $input = ['name' => 'Cedar Orchard', 'code' => '034'];
    $this->post($growers, $input)->assertRedirect();
    $this->post($growers, $input)->assertSessionHasErrors(['code'], null, 'grower');
    $grower = $this->daybreak->growers()->sole();
    expect($grower->code)->toBe('034');

    $store = route('operational-sites.store', $this->daybreak);
    $farmInput = ['grower_id' => $grower->id, 'name' => 'Cedar North', 'code' => '034-1',
        'operational_site_type_id' => OperationalSiteType::whereName('Farm')->sole()->id];
    $this->post($store, $farmInput)->assertRedirect();
    $this->post($store, $farmInput)->assertSessionHasErrors('code');
    $farm = $grower->sites()->sole();
    $facility = ['name' => $farm->name, 'grower_id' => $grower->id,
        'operational_site_type_id' => OperationalSiteType::whereName('Packing Facility')->sole()->id];
    $this->post($store, $facility)->assertSessionHasErrors('code');
    $this->post($store, $facility + ['code' => 'P01'])->assertRedirect();
    $packing = $grower->sites()->where('code', 'P01')->sole();
    $secondFarm = OperationalSite::factory()->for($this->daybreak)->create();
    $change = route('operational-sites.assignments.save', [$this->daybreak, $packing]);
    foreach ([$packing, OperationalSite::factory()->for($this->cloudbank)->create()] as $invalid) {
        $this->put($change, ['farm_id' => $invalid->id])->assertSessionHasErrors('farm_id');
    }
    $codes = ['packing_house_code' => '01', 'production_ph_code' => '001'];
    $this->put($change, ['farm_id' => $farm->id, 'packing_house_code' => '01'])->assertSessionHasErrors('production_ph_code');
    $this->put($change, ['farm_id' => $farm->id] + $codes)->assertSessionHasNoErrors();
    $this->put($change, ['farm_id' => $secondFarm->id] + $codes)->assertSessionHasErrors('production_ph_code');
    $this->put($change, ['farm_id' => $secondFarm->id, 'packing_house_code' => '01', 'production_ph_code' => '002'])->assertSessionHasNoErrors();
    $this->post($store, $facility + ['code' => 'P02'])->assertRedirect();
    $secondFacility = $grower->sites()->where('code', 'P02')->sole();
    $this->put(route('operational-sites.assignments.save', [$this->daybreak, $secondFacility]), ['farm_id' => $farm->id])->assertSessionHasNoErrors();
    $this->get(route('operational-sites.show', [$this->daybreak, $farm]))->assertInertia(fn (AssertableInertia $page) => $page->has('assignments', 2));
    $this->get(route('operational-sites.show', [$this->daybreak, $packing]))->assertInertia(fn (AssertableInertia $page) => $page->has('assignments', 2)
        ->where('assignments', fn ($rows) => collect($rows)->keyBy('id')->get($secondFarm->id)['grower']['id'] === $secondFarm->grower_id));
    $this->delete(route('operational-sites.assignments.remove', [$this->daybreak, $packing, $secondFarm]))->assertRedirect();
    expect($packing->farms()->count())->toBe(1)->and($farm->facilities()->count())->toBe(2);
});

test('editing growers and sites preserves their identities and independent farm and facility codes', function () {
    setPermissionsTeamId($this->daybreak->id);
    $this->member->assignRole('Organization Administrator');
    $this->actingAs($this->member)->put(route('organizations.activate', $this->daybreak));
    $farm = OperationalSite::factory()->for($this->daybreak)->create(['code' => '001-1']);
    $grower = $farm->grower;
    $other = Grower::factory()->for($this->daybreak)->create();
    $facility = OperationalSite::factory()->for($this->daybreak)->for($grower)->create([
        'operational_site_type_id' => OperationalSiteType::whereName('Packing Facility')->sole()->id,
        'code' => $farm->code,
    ]);
    $growerUrl = route('operational-sites.growers.update', [$this->daybreak, $grower]);
    $this->patch($growerUrl, ['name' => 'North Orchard', 'code' => $other->code])->assertSessionHasErrors('code', null, 'editGrower');
    $this->patch($growerUrl, ['name' => 'North Orchard', 'code' => '007'])->assertRedirect(route('growers.index', $this->daybreak));
    expect($grower->refresh()->name)->toBe('North Orchard')->and($grower->code)->toBe('007');
    $farmUrl = route('operational-sites.update', [$this->daybreak, $farm]);
    $input = ['name' => 'North Farm', 'code' => '007-01'];
    $this->patch($farmUrl, $input + ['grower_id' => $other->id])->assertSessionHasErrors('grower_id', null, 'editSite');
    $otherFarm = OperationalSite::factory()->for($this->daybreak)->for($grower)->create();
    $this->patch($farmUrl, ['name' => 'North Farm', 'code' => $otherFarm->code])->assertSessionHasErrors('code', null, 'editSite');
    $this->patch($farmUrl, $input)->assertRedirect(route('operational-sites.show', [$this->daybreak, $farm]));
    expect($farm->refresh()->name)->toBe('North Farm')->and($farm->code)->toBe('007-01')
        ->and($facility->refresh()->code)->toBe('001-1');
    $facilityUrl = route('operational-sites.update', [$this->daybreak, $facility]);
    $this->patch($facilityUrl, ['name' => 'North Packing', 'code' => 'P01'])->assertSessionHasNoErrors()->assertRedirect();
    expect($facility->refresh()->name)->toBe('North Packing')->and($facility->code)->toBe('P01');
    foreach (['grower.updated', 'operational_site.updated'] as $action) {
        $this->assertDatabaseHas('audit_events', ['action' => $action, 'organization_id' => $this->daybreak->id, 'user_id' => $this->member->id]);
    }
    $foreign = OperationalSite::factory()->for($this->cloudbank)->create();
    $this->patch(route('operational-sites.update', [$this->daybreak, $foreign]), $input)->assertNotFound();
    $this->patch(route('operational-sites.growers.update', [$this->daybreak, $foreign->grower]), $input)->assertNotFound();
});

test('grower and site directory forms scope records to the active organization', function () {
    setPermissionsTeamId($this->daybreak->id);
    $this->member->assignRole('Organization Administrator');
    $this->actingAs($this->member)->put(route('organizations.activate', $this->daybreak));
    $grower = Grower::factory()->for($this->daybreak)->create();
    $foreign = OperationalSite::factory()->for($this->cloudbank)->create();
    $this->get(route('growers.index', $this->daybreak))->assertInertia(fn (AssertableInertia $page) => $page->has('growers.data', 1)->where('growers.data.0.id', $grower->id));
    $this->get(route('growers.show', [$this->daybreak, $grower]))->assertInertia(fn (AssertableInertia $page) => $page->component('grower')->has('sites.data', 0));
    $this->get(route('growers.create', $this->daybreak))->assertInertia(fn (AssertableInertia $page) => $page->component('grower-form')->where('grower', null));
    $this->get(route('growers.edit', [$this->daybreak, $grower]))->assertInertia(fn (AssertableInertia $page) => $page->where('grower.id', $grower->id));
    $this->get(route('operational-sites.create', $this->daybreak))->assertInertia(fn (AssertableInertia $page) => $page->has('growers', 1));
    $this->get(route('growers.edit', [$this->daybreak, $foreign->grower_id]))->assertNotFound();
    $this->get(route('operational-sites.edit', [$this->daybreak, $foreign]))->assertNotFound();
});

test('independent facilities have optional local operators and organization-wide codes', function () {
    setPermissionsTeamId($this->daybreak->id);
    $this->member->assignRole('Organization Administrator');
    $this->actingAs($this->member)->put(route('organizations.activate', $this->daybreak));
    $url = route('operational-sites.store', $this->daybreak);
    $fields = ['name' => 'Estuary Packing', 'code' => 'P-08'];
    $this->post($url, $fields + ['operational_site_type_id' => OperationalSiteType::whereName('Farm')->sole()->id])->assertSessionHasErrors('grower_id');
    $input = $fields + ['operational_site_type_id' => OperationalSiteType::whereName('Packing Facility')->sole()->id];
    $this->post($url, $input)->assertSessionHasNoErrors();
    $site = $this->daybreak->operationalSites()->sole();
    expect($site->grower_id)->toBeNull()->and($site->farms()->count())->toBe(0);
    $archive = route('directory.archive', [$this->daybreak, 'operational-sites', $site->id]);
    $this->put($archive, ['archived' => true])->assertSessionHasNoErrors();
    $this->put($archive, ['archived' => false])->assertSessionHasNoErrors();
    $grower = Grower::factory()->for($this->daybreak)->create();
    $foreign = Grower::factory()->for($this->cloudbank)->create();
    $this->post($url, $input + ['grower_id' => $grower->id])->assertSessionHasErrors('code');
    $edit = route('operational-sites.update', [$this->daybreak, $site]);
    $this->patch($edit, $fields + ['grower_id' => $foreign->id])->assertSessionHasErrors('grower_id', null, 'editSite');
    $this->patch($edit, $fields + ['grower_id' => $grower->id])->assertSessionHasNoErrors();
    expect($site->refresh()->grower_id)->toBe($grower->id);
    $this->patch($edit, $fields + ['grower_id' => null])->assertSessionHasNoErrors();
    expect($site->refresh()->grower_id)->toBeNull();
});

test('box codes resolve to parent farms and remain reserved after archival within each organization', function () {
    setPermissionsTeamId($this->daybreak->id);
    $this->member->assignRole('Organization Administrator');
    $this->actingAs($this->member)->put(route('organizations.activate', $this->daybreak));
    $parent = OperationalSite::factory()->for($this->daybreak)->create(['code' => 'Orchard', 'box_farm_code' => '012']);
    $parent->subFarms()->create(['name' => 'East parcel']);
    $other = OperationalSite::factory()->for($this->cloudbank)->create(['code' => '012']);
    $other->subFarms()->create(['name' => 'West parcel']);
    $this->get(route('operational-sites.show', [$this->daybreak, $parent]))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('subFarms', 1)->where('subFarms.0.name', 'East parcel')->where('site.box_farm_code', '012'));
    $parent->delete();
    $this->post(route('operational-sites.store', $this->daybreak), [
        'name' => 'Another farm', 'code' => '012', 'grower_id' => $parent->grower_id,
        'operational_site_type_id' => $parent->operational_site_type_id,
    ])->assertSessionHasErrors('box_farm_code');
});
