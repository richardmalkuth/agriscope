<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Inspections\Models\OperationalIssue;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    $this->other = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    $this->manager = User::factory()->create();
    $this->worker = User::factory()->create();
    $this->portal = User::factory()->create();
    $this->outsider = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org);
    app(ConfigureOrganizationRoles::class)->handle($this->other, $this->outsider);
    setPermissionsTeamId($this->org->id);
    foreach ([[$this->manager, 'Operations Manager'], [$this->worker, 'Data Encoder'], [$this->portal, 'Operations Manager']] as [$user,$role]) {
        $user->organizations()->attach($this->org, ['portal_only' => $user->is($this->portal)]);
        $user->assignRole($role);
    }
    $grower = Grower::factory()->for($this->org)->create();
    $site = OperationalSite::factory()->for($this->org)->for($grower)->create();
    $this->issueData = ['operational_site_id' => $site->id, 'category' => 'Handling', 'severity' => 'Medium', 'description' => 'Cartons damaged before loading.'];
    $this->taskData = ['required_action' => 'Replace damaged cartons', 'due_date' => '2027-02-10', 'assignee_id' => $this->worker->id];
    $this->actingAs($this->worker)->put(route('organizations.activate', $this->org));
    $this->post(route('issues.store', $this->org), $this->issueData)->assertSessionHasNoErrors();
    $this->issue = OperationalIssue::sole();
    $this->scope = [$this->org, $this->issue->id];
});

test('staff record site issues and managers assign only eligible internal staff', function () {
    $this->get(route('issues.create', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->has('sites', 1));
    $this->get(route('issues.index', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->where('records.data.0.description', $this->issueData['description']));
    $this->post(route('issues.tasks.store', $this->scope), $this->taskData)->assertForbidden();
    $this->post(route('issues.store', $this->org), array_replace($this->issueData, ['severity' => 'Unknown', 'operational_site_id' => 999999]))->assertSessionHasErrors(['severity', 'operational_site_id']);
    $this->actingAs($this->manager);
    $this->get(route('issues.tasks.create', $this->scope))->assertInertia(fn (AssertableInertia $p) => $p->has('assignees', 2));
    foreach ([$this->portal, $this->outsider] as $invalid) {
        $this->post(route('issues.tasks.store', $this->scope), array_replace($this->taskData, ['assignee_id' => $invalid->id]))->assertSessionHasErrors('assignee_id');
    }
    $this->post(route('issues.tasks.store', $this->scope), $this->taskData)->assertRedirect(route('issues.show', $this->scope));
    $this->get(route('issues.show', $this->scope))->assertInertia(fn (AssertableInertia $p) => $p->where('issue.tasks.0.status', 'Open')->where('history.0.action', 'corrective_task.assigned'));
});

test('assignee submits evidence and an independent reviewer closes or reopens with preserved history', function () {
    $this->actingAs($this->manager)->post(route('issues.tasks.store', $this->scope), $this->taskData);
    $task = $this->issue->tasks()->sole();
    $url = route('issues.tasks.transition', [...$this->scope, $task->id]);
    $this->post($url, ['revision' => 1, 'status' => 'In Progress'])->assertForbidden();
    $this->actingAs($this->worker)->post($url, ['revision' => 1, 'status' => 'Closed'])->assertSessionHasErrors('status');
    $this->post($url, ['revision' => 1, 'status' => 'In Progress'])->assertSessionHasNoErrors();
    $this->post($url, ['revision' => 2, 'status' => 'Pending Verification'])->assertSessionHasErrors('note');
    $evidence = ['revision' => 2, 'status' => 'Pending Verification', 'note' => 'Replaced four damaged cartons.'];
    $this->post($url, $evidence)->assertSessionHasNoErrors();
    setPermissionsTeamId($this->org->id);
    $this->worker->assignRole('Operations Manager');
    $this->post($url, ['revision' => 3, 'status' => 'Closed'])->assertForbidden();
    $this->actingAs($this->manager)->post($url, ['revision' => 3, 'status' => 'Closed'])->assertSessionHasNoErrors();
    $this->post($url, ['revision' => 4, 'status' => 'Reopened'])->assertSessionHasErrors('note');
    $this->post($url, ['revision' => 4, 'status' => 'Reopened', 'note' => 'One carton needs another check.'])->assertSessionHasNoErrors();
    $this->actingAs($this->worker)->post($url, ['revision' => 5, 'status' => 'In Progress'])->assertSessionHasNoErrors();
    $this->post($url, $evidence)->assertSessionHasErrors('revision');
    $this->get(route('issues.show', $this->scope))->assertInertia(fn (AssertableInertia $p) => $p->where('issue.tasks.0.status', 'In Progress')->has('history', 7)
        ->where('history.1.details.to', 'Reopened')->where('history.2.details.to', 'Closed')->where('history.3.details.note', $evidence['note']));
});

test('internal issues and task writes remain scoped across tenants customers and disabled workflows', function () {
    $this->actingAs($this->manager)->post(route('issues.tasks.store', $this->scope), $this->taskData);
    $task = $this->issue->tasks()->sole();
    $this->actingAs($this->portal);
    $this->get(route('issues.index', $this->org))->assertForbidden();
    $this->get(route('issues.show', $this->scope))->assertForbidden();
    $this->post(route('issues.store', $this->org), $this->issueData)->assertForbidden();
    $this->post(route('issues.tasks.store', $this->scope), $this->taskData)->assertForbidden();
    $this->post(route('issues.tasks.transition', [...$this->scope, $task->id]))->assertForbidden();
    $this->actingAs($this->outsider)->put(route('organizations.activate', $this->other));
    $this->get(route('issues.show', $this->scope))->assertNotFound();
    $this->get(route('issues.index', $this->other))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0));
    $this->get(route('issues.show', [$this->other, $this->issue->id]))->assertNotFound();
    $this->post(route('issues.store', $this->other), $this->issueData)->assertSessionHasErrors('operational_site_id');
    $this->post(route('issues.tasks.transition', [$this->other, $this->issue->id, $task->id]))->assertNotFound();
    $this->actingAs($this->manager)->put(route('organizations.activate', $this->org));
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->get(route('issues.show', $this->scope))->assertForbidden();
    $this->post(route('issues.tasks.store', $this->scope), $this->taskData)->assertForbidden();
    expect(DB::table('audit_events')->where('operational_issue_id', $this->issue->id)->count())->toBe(2);
});
