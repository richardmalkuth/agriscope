<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Customer;
use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Inspections\Models\OperationalIssue;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    $this->manager = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $this->manager);
    setPermissionsTeamId($this->org->id);
    $this->manager->assignRole('Operations Manager');
    $grower = Grower::factory()->for($this->org)->create();
    $this->site = OperationalSite::factory()->for($this->org)->for($grower)->create();
    [$this->customer,$this->neighbor] = Customer::factory()->count(2)->for($this->org)->create();
    $this->viewer = User::factory()->create();
    $this->viewer->organizations()->attach($this->org, ['portal_only' => true]);
    $this->viewer->assignRole('Customer Viewer');
    foreach ([$this->customer, $this->neighbor] as $customer) {
        $customer->growers()->attach($grower, ['organization_id' => $this->org->id]);
        DB::table('customer_site_publications')->insert(['customer_id' => $customer->id, 'organization_id' => $this->org->id, 'grower_id' => $grower->id, 'operational_site_id' => $this->site->id]);
        DB::table('customer_users')->insert(['organization_id' => $this->org->id, 'customer_id' => $customer->id, 'user_id' => $this->viewer->id, 'role' => 'Customer Viewer', 'site_ids' => json_encode([$this->site->id])]);
    }
    $this->actingAs($this->manager)->put(route('organizations.activate', $this->org));
    $this->post(route('issues.store', $this->org), ['operational_site_id' => $this->site->id, 'category' => 'Handling', 'severity' => 'Medium', 'description' => 'Internal observations'])->assertSessionHasNoErrors();
    $this->issue = OperationalIssue::sole();
    $this->post(route('issues.tasks.store', [$this->org, $this->issue]), ['required_action' => 'Replace damaged cartons', 'assignee_id' => $this->manager->id, 'due_date' => '2027-01-05'])->assertSessionHasNoErrors();
    $this->task = $this->issue->tasks()->sole();
    $this->staffRoute = [$this->org, $this->issue, $this->task];
    $this->publication = [...$this->staffRoute, $this->customer];
    $this->portal = [$this->org, $this->customer];
});

test('publication is explicit per customer and task, exposes only customer fields and can be withdrawn', function () {
    $detail = route('portal-tasks.show', [...$this->portal, $this->task]);
    $this->actingAs($this->viewer)->get($detail)->assertNotFound();
    $this->actingAs($this->manager)->get(route('issues.tasks.publications.index', $this->staffRoute))->assertInertia(fn (AssertableInertia $p) => $p->has('customers', 2));
    $publish = route('issues.tasks.publications.publish', $this->publication);
    $this->put($publish)->assertRedirect();
    $this->put($publish)->assertRedirect();
    $this->post(route('issues.tasks.transition', $this->staffRoute), ['revision' => 1, 'status' => 'In Progress', 'note' => 'Staff note'])->assertSessionHasNoErrors();
    $this->actingAs($this->viewer)->get($detail)->assertInertia(fn (AssertableInertia $p) => $p->where('task', [
        'id' => $this->task->id, 'required_action' => 'Replace damaged cartons', 'due_date' => '2027-01-05', 'status' => 'In Progress',
    ])->missing('issue')->missing('history'));
    $this->get(route('portal-tasks.index', $this->portal))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 1)->missing('records.data.0.assignee_id')->missing('records.data.0.operational_issue_id'));
    $this->get(route('portal-tasks.show', [$this->org, $this->neighbor, $this->task]))->assertNotFound();
    $this->get(route('portal-tasks.index', [$this->org, $this->neighbor]))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0));
    $this->get(route('issues.show', [$this->org, $this->issue]))->assertForbidden();
    $this->put($publish)->assertForbidden();
    $this->actingAs($this->manager)->delete(route('issues.tasks.publications.withdraw', $this->publication))->assertRedirect();
    $this->actingAs($this->viewer)->get($detail)->assertNotFound();
    expect(DB::table('audit_events')->where('action', 'corrective_task.published')->count())->toBe(1);
    $this->assertDatabaseHas('audit_events', ['operational_issue_id' => $this->issue->id, 'action' => 'corrective_task.withdrawn']);
});

test('tenant, workflow, site publication and user site scopes are rechecked on direct requests', function () {
    $foreign = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    $foreignCustomer = Customer::factory()->for($foreign)->create();
    $this->put(route('issues.tasks.publications.publish', [...$this->staffRoute, $foreignCustomer]))->assertNotFound();
    $this->put(route('issues.tasks.publications.publish', $this->publication))->assertRedirect();
    $detail = route('portal-tasks.show', [...$this->portal, $this->task]);
    $this->actingAs($this->viewer)->get(route('portal-tasks.show', [$foreign, $foreignCustomer, $this->task]))->assertNotFound();
    DB::table('customer_users')->where('customer_id', $this->customer->id)->update(['site_ids' => '[]']);
    $this->get($detail)->assertNotFound();
    $this->get(route('portal-tasks.index', $this->portal))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0));
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->get($detail)->assertForbidden();
    $this->actingAs($this->manager)->put(route('issues.tasks.publications.publish', $this->publication))->assertForbidden();
    $this->org->forceFill(['enabled_workflows' => ['inspection']])->save();
    $sitePublication = DB::table('customer_site_publications')->where('customer_id', $this->customer->id)->sole();
    DB::table('customer_site_publications')->where('customer_id', $this->customer->id)->delete();
    $this->put(route('issues.tasks.publications.publish', $this->publication))->assertNotFound();
    DB::table('customer_site_publications')->insert((array) $sitePublication);
    DB::table('customer_users')->where('customer_id', $this->customer->id)->update(['site_ids' => json_encode([$this->site->id])]);
    $this->actingAs($this->viewer)->get($detail)->assertNotFound();
});
