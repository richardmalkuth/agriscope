<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->member = User::factory()->create();
    $this->org = Organization::factory()->create(['enabled_workflows' => ['production']]);
    app(ConfigureOrganizationRoles::class)->handle($this->org, $this->member);
    $this->foreign = Organization::factory()->create(['enabled_workflows' => ['production']]);
    $this->farm = OperationalSite::factory()->for($this->org)->create();
    $this->foreignFarm = OperationalSite::factory()->for($this->foreign)->create();
    $this->item = ProductSpecification::factory()->for($this->org)->create(['enabled' => false]);
    $this->record = [
        'organization_id' => $this->org->id, 'farm_id' => $this->farm->id, 'commodity_id' => DB::table('commodities')->where('code', 'banana')->value('id'),
        'product_specification_id' => $this->item->id, 'grade' => 'A', 'iso_year' => 2026, 'iso_week' => 53, 'produced_boxes' => 100,
    ];
    $this->url = route('production.history', $this->org);
    $this->actingAs($this->member)->put(route('organizations.activate', $this->org))->assertRedirect();
});

test('history filters ISO weeks within the selected farm and sums each recorded grade once', function () {
    $otherFarm = OperationalSite::factory()->for($this->org)->create();
    $foreignItem = ProductSpecification::factory()->for($this->foreign)->create();
    foreach ([[], ['grade' => 'B', 'produced_boxes' => 20], ['iso_week' => 48], ['iso_week' => 36], ['iso_year' => 2027, 'iso_week' => 1], ['farm_id' => $otherFarm->id], ['organization_id' => $this->foreign->id, 'farm_id' => $this->foreignFarm->id, 'product_specification_id' => $foreignItem->id]] as $change) {
        DB::table('weekly_production_records')->insert(array_replace($this->record, $change));
    }
    foreach ([['week' => 53, 'total' => 120], ['period' => 13, 'total' => 120], ['quarter' => 4, 'total' => 220]] as $case) {
        $total = $case['total'];
        unset($case['total']);
        $this->get($this->url.'?'.http_build_query(['year' => 2026, 'farm_id' => $this->farm->id] + $case))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('weekly-production-history')
                ->where('totalBoxes', fn ($value) => (int) $value === $total)->where('rows.data.0.farm_week_boxes', fn ($value) => (int) $value === 120)
                ->where('rows.data.0.brand', $this->item->brand)->has('farms', 2));
    }
    $this->get($this->url.'?year=2025&week=53')->assertSessionHasErrors('week');
});

test('production history denies inactive tenants, foreign farm filters, disabled workflows and portal roles', function () {
    $this->get(route('production.history', $this->foreign))->assertNotFound();
    $this->get($this->url.'?farm_id='.$this->foreignFarm->id)->assertSessionHasErrors('farm_id');
    $viewer = User::factory()->create();
    $viewer->organizations()->attach($this->org, ['portal_only' => true]);
    setPermissionsTeamId($this->org->id);
    $viewer->assignRole('Customer Administrator');
    $viewer->givePermissionTo('production.view');
    $this->actingAs($viewer)->put(route('organizations.activate', $this->org));
    $this->get($this->url)->assertForbidden();
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->actingAs($this->member)->get($this->url)->assertForbidden();
});

test('production history distinguishes unset quantities from explicitly recorded zero boxes', function () {
    DB::table('weekly_production_records')->insert(array_replace($this->record, ['produced_boxes' => null]));
    $this->get($this->url.'?year=2026')->assertInertia(fn (AssertableInertia $page) => $page->where('totalBoxes', null)->where('rows.data.0.produced_boxes', null));
    DB::table('weekly_production_records')->update(['produced_boxes' => 0]);
    $this->get($this->url.'?year=2026')->assertInertia(fn (AssertableInertia $page) => $page->where('rows.data.0.produced_boxes', '0')->where('totalBoxes', fn ($value) => $value !== null && (int) $value === 0));
});
