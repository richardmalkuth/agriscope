<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Grower;
use App\Models\HelpArticleVersion;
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
    foreach ([[$this->manager, 'Manager'], [$this->worker, 'Encoder'], [$this->portal, 'Manager']] as [$user,$role]) {
        $user->organizations()->attach($this->org, ['portal_only' => $user->is($this->portal)]);
        $user->assignRole($role);
    }
    $grower = Grower::factory()->for($this->org)->create();
    $site = OperationalSite::factory()->for($this->org)->for($grower)->create();
    $this->issueData = ['operational_site_id' => $site->id, 'category' => 'Personnel Handling', 'severity' => 'Major', 'description' => 'Cartons damaged before loading.'];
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
    $this->worker->assignRole('Manager');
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

test('open tasks become overdue on the register and dashboard at midnight in Manila', function () {
    $this->travelTo(new DateTimeImmutable('2027-02-10 15:59:59 UTC'));
    $this->actingAs($this->manager)->post(route('issues.tasks.store', $this->scope), $this->taskData)->assertRedirect();
    $register = route('issues.tasks.index', [$this->org, 'scope' => 'open', 'overdue' => 1]);

    $this->get($register)->assertInertia(fn (AssertableInertia $page) => $page->has('records.data', 0));
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('inspectionFollowUp.overdue', 0));

    $this->travelTo(new DateTimeImmutable('2027-02-10 16:00:00 UTC'));
    $this->get($register)->assertInertia(fn (AssertableInertia $page) => $page
        ->has('records.data', 1)->where('records.data.0.due_date', '2027-02-10'));
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('inspectionFollowUp.overdue', 1)->where('inspectionFollowUp.overdueTasks.0.dueDate', '2027-02-10'));
});

test('the corrective task register scopes personal work, independent reviews and overdue dates', function () {
    $this->travelTo(now()->setDate(2027, 2, 10)->startOfDay());
    $rows = [
        ['Overdue repair', $this->worker, 'Reopened', '2027-02-09'],
        ['Review own submission', $this->manager, 'Pending Verification', '2027-02-09'],
        ['Awaiting review', $this->worker, 'Pending Verification', '2027-02-09'],
        ['Completed repair', $this->worker, 'Closed', '2027-02-09'],
        ['Due today', $this->worker, 'In Progress', '2027-02-10'],
        ['Future work', $this->manager, 'Open', '2027-02-11'],
    ];
    foreach ($rows as [$action, $assignee, $status, $due]) {
        DB::table('corrective_tasks')->insert(['operational_issue_id' => $this->issue->id, 'assignee_id' => $assignee->id,
            'required_action' => $action, 'status' => $status, 'due_date' => $due]);
    }
    $url = route('issues.tasks.index', $this->org);
    $this->get($url.'?scope=mine')->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 4)->where('canReview', false));
    $this->get($url.'?scope=review')->assertForbidden();
    $this->get($url.'?scope=mine&overdue=1')->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 1)->where('records.data.0.required_action', 'Overdue repair'));
    $this->actingAs($this->manager)->get($url)->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 6)->where('records.data.0.operational_issue_id', $this->issue->id)->where('records.data.0.assignee_name', $this->worker->name)->where('records.data.0.site_name', $this->issue->site->name));
    $this->get($url.'?scope=open')->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 3)->where('scope', 'open'));
    $this->get($url.'?scope=open&overdue=1')->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 1)->where('overdue', true));
    $this->get($url.'?scope=review')->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 1)->where('records.data.0.required_action', 'Awaiting review'));
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $p) => $p
        ->where('inspectionFollowUp.open', 3)->where('inspectionFollowUp.overdue', 1)
        ->where('inspectionFollowUp.pendingVerification', 1)->where('inspectionFollowUp.recentIssues', [])
        ->has('inspectionFollowUp.overdueTasks', 1)
        ->where('inspectionFollowUp.overdueTasks.0.action', 'Overdue repair')
        ->where('inspectionFollowUp.overdueTasks.0.dueDate', '2027-02-09')
        ->where('inspectionFollowUp.overdueTasks.0.issueId', $this->issue->id));
    $this->actingAs($this->portal)->get($url)->assertForbidden();
    $this->actingAs($this->outsider)->put(route('organizations.activate', $this->other));
    $this->get($url)->assertNotFound();
    $this->get(route('issues.tasks.index', $this->other))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0));
    $this->actingAs($this->manager)->put(route('organizations.activate', $this->org));
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->get($url)->assertForbidden();
});

test('dashboard follow-up shows only recent farm report issues and tasks in the active organization to reviewers', function () {
    $this->travelTo(now()->setDate(2027, 2, 10)->startOfDay());
    $farm = $this->issue->site;
    $farmIssues = [];
    for ($number = 1; $number <= 6; $number++) {
        $farmIssues[] = DB::table('operational_issues')->insertGetId([
            'organization_id' => $this->org->id, 'operational_site_id' => $farm->id,
            'reported_by' => $this->manager->id, 'source_reporting_week' => '2027-W05',
            'category' => 'Other', 'custom_category' => 'Packing checks',
            'severity' => 'Major', 'description' => "Missed packing check {$number}.",
        ]);
    }
    $foreignFarm = OperationalSite::factory()->for($this->other)->create();
    $foreignIssue = DB::table('operational_issues')->insertGetId([
        'organization_id' => $this->other->id, 'operational_site_id' => $foreignFarm->id,
        'reported_by' => $this->outsider->id, 'source_reporting_week' => '2027-W05',
        'category' => 'Product Quality', 'severity' => 'Critical', 'description' => 'Separate organization issue.',
    ]);
    DB::table('corrective_tasks')->insert([
        'operational_issue_id' => $foreignIssue, 'assignee_id' => $this->outsider->id,
        'required_action' => 'Review the packing checks', 'status' => 'Open', 'due_date' => '2027-02-09',
    ]);
    $dashboard = route('dashboard');
    $this->actingAs($this->manager)->get($dashboard)->assertInertia(fn (AssertableInertia $p) => $p
        ->where('inspectionFollowUp.open', 0)->where('inspectionFollowUp.overdue', 0)->where('inspectionFollowUp.overdueTasks', [])
        ->has('inspectionFollowUp.recentIssues', 5)
        ->where('inspectionFollowUp.recentIssues.0.id', $farmIssues[5])
        ->where('inspectionFollowUp.recentIssues.0.farm', $farm->name)
        ->where('inspectionFollowUp.recentIssues.0.reportingWeek', '2027-W05')
        ->where('inspectionFollowUp.recentIssues.0.category', 'Packing checks')
        ->where('inspectionFollowUp.recentIssues.0.severity', 'Major')
        ->where('inspectionFollowUp.recentIssues.4.id', $farmIssues[1]));
    $this->actingAs($this->worker)->get($dashboard)
        ->assertInertia(fn (AssertableInertia $p) => $p->where('inspectionFollowUp', null));
    $this->actingAs($this->portal)->get($dashboard)
        ->assertInertia(fn (AssertableInertia $p) => $p->where('inspectionFollowUp', null));
    $systemAdministrator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $systemAdministrator->id]);
    $this->actingAs($systemAdministrator)->put(route('organizations.activate', $this->other))->assertRedirect();
    $this->get($dashboard)->assertInertia(fn (AssertableInertia $p) => $p
        ->where('inspectionFollowUp.open', 1)->where('inspectionFollowUp.overdue', 1)
        ->has('inspectionFollowUp.overdueTasks', 1)->where('inspectionFollowUp.overdueTasks.0.issueId', $foreignIssue)
        ->has('inspectionFollowUp.recentIssues', 1)->where('inspectionFollowUp.recentIssues.0.id', $foreignIssue));
    $this->other->forceFill(['enabled_workflows' => []])->save();
    $this->get($dashboard)->assertInertia(fn (AssertableInertia $p) => $p->where('inspectionFollowUp', null));
});

test('issue help follows the current staff member through assignment, submission and independent verification', function () {
    setPermissionsTeamId($this->org->id);
    $this->manager->syncRoles(['Organization Administrator']);
    $page = route('issues.show', $this->scope);
    $this->actingAs($this->manager)->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 0));
    $guide = HelpArticleVersion::where('slug', HelpArticleVersion::STAFF_GUIDE)->sole();
    $guide->forceFill(['published_at' => now()])->save();
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 1)->where('helpSections.0.heading', 'Assign the corrective work'));
    $this->actingAs($this->worker)->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 0));
    $this->actingAs($this->manager)->post(route('issues.tasks.store', $this->scope), $this->taskData)->assertSessionHasNoErrors();
    $task = $this->issue->tasks()->sole();
    $this->post(route('issues.tasks.store', $this->scope), $this->taskData)->assertSessionHasNoErrors();
    $this->actingAs($this->worker)->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 0));
    $url = route('issues.tasks.transition', [...$this->scope, $task->id]);
    $this->post($url, ['revision' => 1, 'status' => 'In Progress'])->assertSessionHasNoErrors();
    $this->post($url, ['revision' => 2, 'status' => 'Pending Verification', 'note' => 'Replaced the cartons.'])->assertSessionHasNoErrors();
    setPermissionsTeamId($this->org->id);
    $this->worker->assignRole('Organization Administrator');
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 2)->where('helpSections.1.heading', 'Submit completion evidence'));
    $this->actingAs($this->manager)->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 2)->where('helpSections.1.heading', 'Verify the fix')->where('helpSections.1.anchor', 'section-7'));
    $this->get(route('help.staff', [$this->org, 'section' => 'section-7']))->assertInertia(fn (AssertableInertia $p) => $p->has('sections', 1)->where('sections.0.heading', 'Verify the fix'));
    $this->post($url, ['revision' => 3, 'status' => 'Closed'])->assertSessionHasNoErrors();
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 1)->where('helpSections.0.heading', 'Assign the corrective work'));
});
