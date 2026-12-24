<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->organization = Organization::factory()->create(['enabled_workflows' => ['production', 'inspection']]);
    $this->user = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->organization);
    setPermissionsTeamId($this->organization->id);
    $this->user->organizations()->attach($this->organization);
    $this->user->assignRole('Manager');
    $this->farm = OperationalSite::factory()->for($this->organization)->create();
    $this->item = ProductSpecification::factory()->for($this->organization)->create();
    $this->banana = DB::table('commodities')->where('code', 'banana')->soleValue('id');
    $this->actingAs($this->user)->put(route('organizations.activate', $this->organization));
});

test('dashboard shows selected week production performance and organization-wide open work', function () {
    DB::table('weekly_production_records')->insert([
        'organization_id' => $this->organization->id,
        'farm_id' => $this->farm->id,
        'commodity_id' => $this->banana,
        'iso_year' => 2026,
        'iso_week' => 52,
        'product_specification_id' => $this->item->id,
        'grade' => $this->item->grade,
        'estimated_boxes' => 100,
        'produced_boxes' => 80,
    ]);
    createDashboardIssue($this->organization, $this->farm, $this->user, 'Unassigned packing concern');
    $closedIssue = createDashboardIssue($this->organization, $this->farm, $this->user, 'Resolved packing concern');
    $openIssue = createDashboardIssue($this->organization, $this->farm, $this->user, 'Active packing concern');
    createDashboardTask($closedIssue, 'Closed', $this->user);
    createDashboardTask($openIssue, 'In Progress', $this->user);

    $this->get(route('dashboard', ['production_week' => '2026-W52']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard')
            ->where('productionSummary.week', '2026-W52')
            ->where('productionSummary.estimatedBoxes', 100)
            ->where('productionSummary.producedBoxes', 80)
            ->where('productionSummary.variance', -20)
            ->where('productionSummary.attainment', '80.0%')
            ->where('productionSummary.incomplete', false)
            ->where('inspectionSummary.openIssues', 2)
            ->where('inspectionSummary.openTasks', 1));
});

test('dashboard marks target attainment incomplete when a week has missing paired values', function () {
    DB::table('weekly_production_records')->insert([
        'organization_id' => $this->organization->id,
        'farm_id' => $this->farm->id,
        'commodity_id' => $this->banana,
        'iso_year' => 2026,
        'iso_week' => 52,
        'product_specification_id' => $this->item->id,
        'grade' => $this->item->grade,
        'estimated_boxes' => 100,
        'produced_boxes' => null,
    ]);

    $this->get(route('dashboard', ['production_week' => '2026-W52']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('productionSummary.estimatedBoxes', 100)
            ->where('productionSummary.producedBoxes', null)
            ->where('productionSummary.variance', null)
            ->where('productionSummary.attainment', 'Incomplete')
            ->where('productionSummary.incomplete', true));
});

test('production trends span the reporting year boundary and rankings require complete positive targets', function () {
    $second = OperationalSite::factory()->for($this->organization)->create();
    $incomplete = OperationalSite::factory()->for($this->organization)->create();
    $zero = OperationalSite::factory()->for($this->organization)->create();
    $foreignOrganization = Organization::factory()->create();
    $foreignFarm = OperationalSite::factory()->for($foreignOrganization)->create();
    $foreignItem = ProductSpecification::factory()->for($foreignOrganization)->create();
    foreach ([
        [$this->farm, $this->item, 2026, 53, 80, 60],
        [$this->farm, $this->item, 2027, 1, 100, 130],
        [$second, $this->item, 2027, 1, 200, 100],
        [$incomplete, $this->item, 2027, 1, 90, null],
        [$zero, $this->item, 2027, 1, 0, 20],
        [$foreignFarm, $foreignItem, 2027, 1, 100, 999],
    ] as [$farm, $item, $year, $week, $estimate, $actual]) {
        DB::table('weekly_production_records')->insert([
            'organization_id' => $farm->organization_id, 'farm_id' => $farm->id,
            'commodity_id' => $this->banana, 'iso_year' => $year, 'iso_week' => $week,
            'product_specification_id' => $item->id, 'grade' => $item->grade,
            'estimated_boxes' => $estimate, 'produced_boxes' => $actual,
        ]);
    }

    $this->get(route('dashboard', ['production_week' => '2027-W01']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('productionSummary.weeklyTrend', 8)
            ->where('productionSummary.weeklyTrend.0', ['week' => '2026-W47', 'estimatedBoxes' => null, 'producedBoxes' => null, 'incomplete' => false])
            ->where('productionSummary.weeklyTrend.6', ['week' => '2026-W53', 'estimatedBoxes' => 80, 'producedBoxes' => 60, 'incomplete' => false])
            ->where('productionSummary.weeklyTrend.7', ['week' => '2027-W01', 'estimatedBoxes' => 390, 'producedBoxes' => 250, 'incomplete' => true])
            ->has('productionSummary.farmRankings', 2)
            ->where('productionSummary.farmRankings.0.farmId', $this->farm->id)
            ->where('productionSummary.farmRankings.0.attainment', 130)
            ->where('productionSummary.farmRankings.1.farmId', $second->id)
            ->where('productionSummary.farmRankings.1.attainment', 50));
});

test('dashboard keeps workflow summaries inside the active organization and hides them from customer portal users', function () {
    $foreignOrganization = Organization::factory()->create(['enabled_workflows' => ['production', 'inspection']]);
    $foreignFarm = OperationalSite::factory()->for($foreignOrganization)->create();
    $foreignItem = ProductSpecification::factory()->for($foreignOrganization)->create();
    DB::table('weekly_production_records')->insert([
        'organization_id' => $foreignOrganization->id,
        'farm_id' => $foreignFarm->id,
        'commodity_id' => $this->banana,
        'iso_year' => 2026,
        'iso_week' => 52,
        'product_specification_id' => $foreignItem->id,
        'grade' => $foreignItem->grade,
        'estimated_boxes' => 900,
        'produced_boxes' => 800,
    ]);
    DB::table('operational_issues')->insert([
        'organization_id' => $foreignOrganization->id,
        'operational_site_id' => $foreignFarm->id,
        'reported_by' => $this->user->id,
        'category' => 'Product Quality',
        'severity' => 'Major',
        'description' => 'Foreign issue',
    ]);

    $this->get(route('dashboard', ['production_week' => '2026-W52']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('productionSummary.estimatedBoxes', null)
            ->where('productionSummary.farmRankings', [])
            ->where('inspectionSummary.openIssues', 0));

    $this->organization->forceFill(['enabled_workflows' => []])->save();
    $this->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('productionSummary', null)
            ->where('inspectionSummary', null)
            ->where('inspectionMetrics', null)
            ->where('inspectionFollowUp', null));
    $this->organization->forceFill(['enabled_workflows' => ['production', 'inspection']])->save();

    $customer = User::factory()->create();
    $customer->organizations()->attach($this->organization, ['portal_only' => true]);
    setPermissionsTeamId($this->organization->id);
    $customer->assignRole('Customer');
    $this->actingAs($customer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('productionSummary', null)
            ->where('inspectionSummary', null)
            ->where('inspectionMetrics', null)
            ->where('inspectionFollowUp', null));
});

test('dashboard rejects an invalid ISO reporting week', function () {
    $this->get(route('dashboard', ['production_week' => '2027-W53']))
        ->assertSessionHasErrors('week');
});

function createDashboardIssue(Organization $organization, OperationalSite $farm, User $user, string $description): int
{
    return DB::table('operational_issues')->insertGetId([
        'organization_id' => $organization->id,
        'operational_site_id' => $farm->id,
        'reported_by' => $user->id,
        'category' => 'Product Quality',
        'severity' => 'Major',
        'description' => $description,
    ]);
}

function createDashboardTask(int $issueId, string $status, User $assignee): void
{
    DB::table('corrective_tasks')->insert([
        'operational_issue_id' => $issueId,
        'assignee_id' => $assignee->id,
        'required_action' => 'Review the packing line',
        'due_date' => '2026-12-31',
        'status' => $status,
    ]);
}
