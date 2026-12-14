<?php

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->seed(OrganizationSeeder::class);
    $this->first = Organization::whereName('Daybreak Fruit Cooperative')->sole();
    $this->second = Organization::whereName('Cloudbank Growers')->sole();
    $this->operator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $this->operator->id]);
});

test('only system administrators can change individual workflow settings and changes are audited once', function () {
    $url = route('platform.organizations.updateWorkflow', [$this->first, 'inspection']);
    $member = User::factory()->create();
    $member->organizations()->attach($this->first);
    setPermissionsTeamId($this->first->id);
    $member->assignRole('Organization Administrator');
    $this->actingAs($member)->put(route('organizations.activate', $this->first));
    $this->put($url, ['enabled' => true])->assertForbidden();

    $this->actingAs($this->operator)->put($url, [])->assertSessionHasErrors('enabled');
    $this->put(route('platform.organizations.updateWorkflow', [$this->first, 'unknown']), ['enabled' => true])->assertNotFound();
    $this->put($url, ['enabled' => true])->assertRedirect(route('platform.organizations.index'));
    $this->put($url, ['enabled' => true])->assertRedirect();
    $this->put(route('platform.organizations.updateWorkflow', [$this->first, 'customer-feedback']), ['enabled' => true])->assertRedirect();
    $this->put($url, ['enabled' => false])->assertRedirect();
    expect($this->first->refresh()->enabled_workflows)->toBe(['customer-feedback'])
        ->and($this->second->refresh()->enabled_workflows)->toBe([]);
    $this->assertDatabaseHas('audit_events', ['organization_id' => $this->first->id, 'user_id' => $this->operator->id, 'action' => 'workflow.disabled']);
    expect(DB::table('audit_events')->where('action', 'workflow.enabled')->count())->toBe(2);
});

test('workflow visibility requires an enabled workflow and permission in the active organization', function () {
    $member = User::factory()->create();
    $member->organizations()->attach([$this->first->id, $this->second->id]);
    foreach ([$this->first, $this->second] as $organization) {
        setPermissionsTeamId($organization->id);
        $member->unsetRelation('roles')->assignRole('Manager');
    }

    $this->actingAs($this->operator)->put(route('platform.organizations.updateWorkflow', [$this->first, 'inspection']), ['enabled' => true])->assertRedirect();
    $this->actingAs($member)->put(route('organizations.activate', $this->first))->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('workflowNavigation.inspection', true)->where('workflowNavigation.inspectionUpload', true)->where('workflowNavigation.production', false));
    $this->put(route('organizations.activate', $this->second))->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('workflowNavigation.inspection', false)->where('workflowNavigation.inspectionUpload', false));

    $viewer = User::factory()->create();
    $viewer->organizations()->attach($this->first);
    setPermissionsTeamId($this->first->id);
    $viewer->assignRole('Customer');
    $this->actingAs($viewer)->put(route('organizations.activate', $this->first))->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('workflowNavigation.inspection', false)->where('workflowNavigation.inspectionUpload', false));

    setPermissionsTeamId($this->first->id);
    $viewer->givePermissionTo('inspection.view');
    $this->get(route('inspection-upload.report', $this->first))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workflowNavigation.inspection', true)
        ->where('workflowNavigation.inspectionUpload', false));
    $this->get(route('inspection-upload.show', $this->first))->assertForbidden();

});
