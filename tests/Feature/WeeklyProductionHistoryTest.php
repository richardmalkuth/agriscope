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
    $this->url = route('production.report.show', $this->org);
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
            ->assertInertia(function (AssertableInertia $page) use ($case, $total): void {
                $page->component('weekly-farm-report')->where('totalBoxes', (string) $total)->has('farms', 2);
                if (isset($case['week'])) {
                    $page->where('report.total', '120')->where('report.rows.0.brand', $this->item->brand)->where('summary', null);
                } else {
                    $page->where('report', null)->where('summary.data.0.iso_week', 53)->where('summary.data.0.boxes', '120');
                }
            });
    }
    $this->get($this->url.'?year=2026&quarter=4')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('summary.data', 2)->where('totalBoxes', '320')->where('report', null));
    $this->get($this->url.'?year=2026&period=12&week=53&farm_id='.$this->farm->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('report', null)->has('summary.data', 0));
    $this->get($this->url.'?year=2025&week=53')->assertSessionHasErrors('week');
});

test('production history denies inactive tenants, foreign farm filters, disabled workflows and portal roles', function () {
    $this->get(route('production.history', $this->foreign))->assertNotFound();
    $this->get($this->url.'?farm_id='.$this->foreignFarm->id)->assertNotFound();
    $this->get(route('production.history', [$this->org, 'farm_id' => $this->foreignFarm->id]))->assertSessionHasErrors('farm_id');
    $viewer = User::factory()->create();
    $viewer->organizations()->attach($this->org, ['portal_only' => true]);
    setPermissionsTeamId($this->org->id);
    $viewer->assignRole('Customer');
    $viewer->givePermissionTo('production.view');
    $this->actingAs($viewer)->put(route('organizations.activate', $this->org));
    $this->get($this->url)->assertForbidden();
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->actingAs($this->member)->get($this->url)->assertForbidden();
});

test('production history distinguishes unset quantities from explicitly recorded zero boxes', function () {
    DB::table('weekly_production_records')->insert(array_replace($this->record, ['produced_boxes' => null]));
    $this->get($this->url.'?year=2026')->assertInertia(fn (AssertableInertia $page) => $page->where('totalBoxes', null)->where('summary.data.0.boxes', null));
    DB::table('weekly_production_records')->update(['produced_boxes' => 0]);
    $this->get($this->url.'?year=2026')->assertInertia(fn (AssertableInertia $page) => $page->where('summary.data.0.boxes', '0')->where('totalBoxes', '0'));
});
