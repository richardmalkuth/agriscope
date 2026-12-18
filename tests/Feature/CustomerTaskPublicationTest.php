<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Customer;
use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\Inspections\Models\OperationalIssue;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    $this->manager = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $this->manager);
    setPermissionsTeamId($this->org->id);
    // Preserve coverage for site-scoped accounts created before role consolidation.
    foreach (['Customer Viewer', 'Customer Operational Site User', Customer::ADMINISTRATOR] as $legacyRole) {
        Role::findOrCreate($legacyRole, 'web');
    }
    $this->manager->assignRole('Manager');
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
    $this->post(route('issues.store', $this->org), ['operational_site_id' => $this->site->id, 'category' => 'Personnel Handling', 'severity' => 'Major', 'description' => 'Internal observations'])->assertSessionHasNoErrors();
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

test('a private photo follows its completion submission through reopening and publishing', function () {
    $disk = Storage::fake('local');
    $url = route('issues.tasks.transition', $this->staffRoute);
    $this->post($url, ['revision' => 1, 'status' => 'In Progress'])->assertSessionHasNoErrors();
    $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/R9sAAAAASUVORK5CYII=');
    $completion = ['revision' => 2, 'status' => 'Pending Verification', 'note' => 'All cartons replaced.'];
    $upload = fn () => UploadedFile::fake()->createWithContent('packing.png', $bytes);
    $this->post($url, $completion + ['photo' => UploadedFile::fake()->createWithContent('broken.png', 'plain text')])->assertSessionHasErrors('photo');
    $this->post($url, $completion + ['photo' => $upload()->size(2049)])->assertSessionHasErrors('photo');
    $this->post($url, array_replace($completion, ['revision' => 1, 'photo' => $upload()]))->assertSessionHasErrors('revision');
    expect($disk->allFiles())->toBeEmpty();
    $this->post($url, $completion + ['photo' => $upload()])->assertSessionHasNoErrors();
    $photo = DB::table('task_completion_photos')->sole();
    $disk->assertExists($photo->path);
    $open = route('issues.completion-photo', [$this->org, $this->issue, $photo->audit_event_id]);
    $reviewer = User::factory()->create();
    $reviewer->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $reviewer->assignRole('Manager');
    $this->actingAs($reviewer)->post($open)->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent($bytes);
    $this->post($url, ['revision' => 3, 'status' => 'Closed', 'photo' => $upload()])->assertSessionHasErrors('photo');
    $this->post($url, ['revision' => 3, 'status' => 'Closed'])->assertSessionHasNoErrors();
    $this->post($url, ['revision' => 4, 'status' => 'Reopened', 'note' => 'Recheck next delivery.'])->assertSessionHasNoErrors();
    $this->get(route('issues.show', [$this->org, $this->issue]))->assertInertia(fn (AssertableInertia $p) => $p->where('history.2.photo_event_id', $photo->audit_event_id)->missing('history.2.path'));
    $this->post($open)->assertOk()->assertStreamedContent($bytes);
    $this->put(route('issues.tasks.publications.publish', $this->publication))->assertRedirect();
    $this->actingAs($this->viewer)->get(route('portal-tasks.show', [...$this->portal, $this->task]))->assertInertia(fn (AssertableInertia $p) => $p->missing('history')->missing('task.photo_event_id'));
    $this->post($open)->assertForbidden();
    $foreign = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    $outsider = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($foreign, $outsider);
    $this->actingAs($outsider)->put(route('organizations.activate', $foreign));
    $this->post($open)->assertNotFound();
    $this->post(route('issues.completion-photo', [$foreign, $this->issue, $photo->audit_event_id]))->assertNotFound();
    $enrolled = User::factory()->withTwoFactor()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $enrolled);
    $this->actingAs($enrolled)->put(route('organizations.activate', $this->org));
    $this->post($open)->assertSessionHasErrors('photo_code_'.$photo->audit_event_id);
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->post($open)->assertForbidden();
});

test('a completion photo is explicitly shared per customer and submission, and withdrawal revokes its exact URL', function () {
    Storage::fake('local');
    $transition = route('issues.tasks.transition', $this->staffRoute);
    $this->post($transition, ['revision' => 1, 'status' => 'In Progress']);
    $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC0lEQVR42mP8/x8AAwMCAO+/R9sAAAAASUVORK5CYII=');
    $this->post($transition, ['revision' => 2, 'status' => 'Pending Verification', 'note' => 'Internal evidence', 'photo' => UploadedFile::fake()->createWithContent('packing.png', $bytes)])->assertSessionHasNoErrors();
    $event = DB::table('task_completion_photos')->sole()->audit_event_id;
    $review = [$this->org, $this->issue, $event];
    $share = route('issues.photos.update', [...$review, $this->customer]);
    $detail = route('portal-tasks.show', [...$this->portal, $this->task]);
    $open = route('portal-tasks.photo', [...$this->portal, $this->task, $event]);
    $this->put($share, ['published' => 1])->assertNotFound();
    foreach ([$this->customer, $this->neighbor] as $customer) {
        $this->put(route('issues.tasks.publications.publish', [...$this->staffRoute, $customer]))->assertRedirect();
    }
    $this->get(route('issues.photos.index', $review))->assertInertia(fn (AssertableInertia $p) => $p->has('customers', 2));
    $this->put($share, ['published' => 1])->assertRedirect();
    $this->put($share, ['published' => 1])->assertRedirect();
    expect(DB::table('audit_events')->where('action', 'completion_photo.published')->count())->toBe(1);

    $this->actingAs($this->viewer)->get($detail)->assertInertia(fn (AssertableInertia $p) => $p->where('photoIds', [$event])->missing('history'));
    $this->post($open)->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent($bytes);
    $this->put($share, ['published' => 0])->assertForbidden();
    $this->get(route('portal-tasks.show', [$this->org, $this->neighbor, $this->task]))->assertInertia(fn (AssertableInertia $p) => $p->where('photoIds', []));
    $this->post(route('portal-tasks.photo', [$this->org, $this->neighbor, $this->task, $event]))->assertNotFound();
    $neighborUser = User::factory()->create();
    $neighborUser->organizations()->attach($this->org, ['portal_only' => true]);
    setPermissionsTeamId($this->org->id);
    $neighborUser->assignRole('Customer Viewer');
    DB::table('customer_users')->insert(['organization_id' => $this->org->id, 'customer_id' => $this->neighbor->id, 'user_id' => $neighborUser->id, 'role' => 'Customer Viewer', 'site_ids' => json_encode([$this->site->id])]);
    $this->actingAs($neighborUser)->get(route('portal-tasks.show', [$this->org, $this->neighbor, $this->task]))->assertOk();
    $this->post($open)->assertNotFound();
    $this->actingAs($this->viewer);
    DB::table('customer_users')->where('customer_id', $this->customer->id)->update(['site_ids' => '[]']);
    $this->post($open)->assertNotFound();
    DB::table('customer_users')->where('customer_id', $this->customer->id)->update(['site_ids' => json_encode([$this->site->id])]);
    $reviewer = User::factory()->create();
    $reviewer->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $reviewer->assignRole('Manager');
    $this->actingAs($reviewer)->post($transition, ['revision' => 3, 'status' => 'Reopened', 'note' => 'Submit another photo.'])->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->post($transition, ['revision' => 4, 'status' => 'In Progress'])->assertSessionHasNoErrors();
    $this->post($transition, ['revision' => 5, 'status' => 'Pending Verification', 'note' => 'Second check.', 'photo' => UploadedFile::fake()->createWithContent('second.png', $bytes)])->assertSessionHasNoErrors();
    $secondEvent = DB::table('task_completion_photos')->max('audit_event_id');
    expect($secondEvent)->not->toBe($event);
    $this->actingAs($this->viewer)->get($detail)->assertInertia(fn (AssertableInertia $p) => $p->where('photoIds', [$event]));
    $this->post(route('portal-tasks.photo', [...$this->portal, $this->task, $secondEvent]))->assertNotFound();
    $this->actingAs($this->manager)->put($share, ['published' => 0])->assertRedirect();
    $this->actingAs($this->viewer)->post($open)->assertNotFound();
    $this->get($detail)->assertInertia(fn (AssertableInertia $p) => $p->where('task.id', $this->task->id)->where('photoIds', []));
    $this->assertDatabaseHas('audit_events', ['operational_issue_id' => $this->issue->id, 'action' => 'completion_photo.withdrawn']);

    $this->actingAs($this->manager)->put($share, ['published' => 1])->assertRedirect();
    $this->delete(route('issues.tasks.publications.withdraw', $this->publication))->assertRedirect();
    $this->put(route('issues.tasks.publications.publish', $this->publication))->assertRedirect();
    $this->actingAs($this->viewer)->post($open)->assertNotFound();
    $this->assertDatabaseCount('customer_photo_publications', 0);
});

test('completion photo uploads can be disabled while text evidence remains available', function () {
    config(['demo.completion_photo_uploads' => false]);
    Storage::fake('local');
    $transition = route('issues.tasks.transition', $this->staffRoute);
    $this->post($transition, ['revision' => 1, 'status' => 'In Progress'])->assertSessionHasNoErrors();
    $completion = ['revision' => 2, 'status' => 'Pending Verification', 'note' => 'Replaced the cartons.'];
    $this->get(route('issues.show', [$this->org, $this->issue]))->assertInertia(fn (AssertableInertia $page) => $page->where('canUploadCompletionPhoto', false));
    $this->post($transition, $completion + ['photo' => UploadedFile::fake()->create('packing.png', 10, 'image/png')])->assertSessionHasErrors('photo');
    $this->assertDatabaseCount('task_completion_photos', 0);
    expect($this->task->fresh()->status)->toBe('In Progress');
    $this->post($transition, $completion)->assertSessionHasNoErrors();
    expect($this->task->fresh()->status)->toBe('Pending Verification');
});
