<?php

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

test('switching organizations immediately changes permissions and record scope', function () {
    $this->seed(OrganizationSeeder::class);
    [$first, $second] = Organization::query()->orderBy('id')->get()->all();
    $unrelated = Organization::factory()->create();
    $user = User::factory()->create();
    $user->organizations()->attach([$first->id, $second->id]);
    foreach ([[$first, 'Operations Manager'], [$second, 'Viewer']] as [$organization, $role]) {
        setPermissionsTeamId($organization->id);
        $user->unsetRelation('roles')->assignRole($role);
    }
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('organizationSwitcher.options', 2)->where('organizationSwitcher.activeId', null)->where('administration.canViewAudit', false));
    $this->put(route('organizations.activate', $unrelated))->assertNotFound();
    $this->put(route('organizations.activate', $first))->assertRedirect(route('dashboard'));
    DB::table('audit_events')->insert(['organization_id' => $second->id, 'action' => 'private', 'occurred_at' => now()]);
    $this->get(route('organizations.audit', $first))->assertInertia(fn (AssertableInertia $page) => $page->where('administration.canViewAudit', true)->where('administration.canManageMembers', false)->has('events', 1)->where('events.0.action', 'organization.selected'));
    $this->put(route('organizations.activate', $second))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('administration.canViewAudit', false));
    $this->get(route('organizations.audit', $first))->assertNotFound();
    $this->get(route('organizations.audit', $second))->assertForbidden();
});

test('revoking membership invalidates the active session and old role grants', function () {
    $this->seed(OrganizationSeeder::class);
    $organization = Organization::query()->firstOrFail();
    $user = User::factory()->create();
    $user->organizations()->attach($organization);
    setPermissionsTeamId($organization->id);
    $user->assignRole('Operations Manager');
    $this->actingAs($user)->put(route('organizations.activate', $organization))->assertRedirect();
    $user->organizations()->detach($organization);
    $this->get(route('organizations.audit', $organization))->assertNotFound()->assertSessionMissing('active_organization_id');
    $this->put(route('organizations.activate', $organization))->assertNotFound();
    $user->organizations()->attach($organization);
    $this->put(route('organizations.activate', $organization))->assertRedirect();
    $this->get(route('organizations.audit', $organization))->assertForbidden();
});

test('audit retention preserves recent organization events', function () {
    $organization = Organization::factory()->create();
    $this->freezeSecond();
    foreach (['expired' => now()->subYearNoOverflow(), 'recent' => now()->subDay()] as $action => $date) {
        DB::table('audit_events')->insert(['organization_id' => $organization->id, 'action' => $action, 'occurred_at' => $date]);
    }
    $this->artisan('audit:prune')->assertSuccessful();
    $this->assertDatabaseMissing('audit_events', ['action' => 'expired']);
    $this->assertDatabaseHas('audit_events', ['action' => 'recent']);
});

test('the sidebar shares only selectable organizations on pages outside the dashboard', function () {
    $organization = Organization::factory()->create();
    Organization::factory()->create();
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('access-requests.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('organizationSwitcher.options', 0)->where('organizationSwitcher.activeId', null));
    $user->organizations()->attach($organization);
    $this->get(route('access-requests.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('organizationSwitcher.options', 1)->where('organizationSwitcher.options.0.id', $organization->id)
        ->where('organizationSwitcher.activeId', null));
    $this->put(route('organizations.activate', $organization))->assertRedirect(route('dashboard'));
    $this->get(route('access-requests.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('organizationSwitcher.activeId', $organization->id));
});
