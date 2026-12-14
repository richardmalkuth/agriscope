<?php

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

test('only a verified system administrator with confirmed two-factor authentication can provision organizations', function () {
    Notification::fake();
    $this->seed(OrganizationSeeder::class);
    $tenant = Organization::firstOrFail();
    $tenantAdmin = User::factory()->withTwoFactor()->create();
    $tenantAdmin->organizations()->attach($tenant);
    setPermissionsTeamId($tenant->id);
    $tenantAdmin->assignRole('Organization Administrator');
    $url = route('platform.organizations.store');
    $payload = ['name' => 'Cedar Orchard', 'administrator_email' => $tenantAdmin->email];
    $this->actingAs($tenantAdmin)->put(route('organizations.activate', $tenant))->assertRedirect();
    $this->get($url)->assertForbidden();
    $this->post($url, $payload)->assertForbidden();

    $platform = User::factory()->unverified()->create();
    DB::table('system_administrators')->insert(['user_id' => $platform->id]);
    $this->actingAs($platform)->post($url, $payload)->assertRedirect(route('verification.notice'));
    $platform->markEmailAsVerified();
    $this->post($url, $payload)->assertRedirect(route('security.edit'));
    $this->assertDatabaseMissing('organizations', ['name' => 'Cedar Orchard']);
});

test('provisioning grants the appointed membership and requires a system administrator to select the organization', function () {
    $platform = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $platform->id]);
    $firstAdmin = User::factory()->create();
    $url = route('platform.organizations.store');
    $this->actingAs($platform)->get($url)->assertOk();
    $this->post($url, ['name' => 'Cedar Orchard', 'administrator_email' => User::factory()->unverified()->create()->email])->assertSessionHasErrors('administrator_email');
    $this->assertDatabaseCount('organizations', 0);
    $this->post($url, ['name' => 'Cedar Orchard', 'administrator_email' => $firstAdmin->email])->assertRedirect(route('platform.organizations.index'));
    $org = Organization::whereName('Cedar Orchard')->sole();
    $this->assertDatabaseHas('audit_events', ['organization_id' => $org->id, 'user_id' => $platform->id, 'action' => 'organization.provisioned']);
    $this->get(route('organizations.audit', $org))->assertNotFound();
    $this->put(route('organizations.activate', $org))->assertRedirect();
    $this->get(route('organizations.audit', $org))->assertOk();
    $this->actingAs($firstAdmin)->put(route('organizations.activate', $org))->assertRedirect();
    $this->get(route('access-reviews.index', $org))->assertForbidden();
    $this->get($url)->assertForbidden();
});

test('demo seeding issues a private platform login once and never elevates a preexisting account', function () {
    app()->detectEnvironment(fn () => 'local');
    $disk = Storage::fake('local');
    $email = 'sysadmin@example.test';
    $existing = User::factory()->create(['email' => $email]);
    $this->seed(DatabaseSeeder::class);
    expect($existing->isSystemAdministrator())->toBeFalse();
    $disk->assertMissing("demo-logins/{$email}.txt");
    $existing->forceDelete();
    $this->seed(DatabaseSeeder::class);
    $platform = User::whereEmail($email)->sole();
    $disk->assertExists("demo-logins/{$email}.txt");
    $this->seed(DatabaseSeeder::class);
    expect($platform->isSystemAdministrator())->toBeTrue()
        ->and($platform->fresh()->password)->toBe($platform->password)
        ->and($platform->organizations()->exists())->toBeFalse();
});

test('system access follows the active organization and ends on revocation', function () {
    Notification::fake();
    $this->seed(OrganizationSeeder::class);
    [$first, $second] = Organization::orderBy('id')->get()->all();
    $admin = User::factory()->create();
    DB::table('system_administrators')->insert(['user_id' => $admin->id]);
    $this->actingAs($admin)->put(route('organizations.activate', $first))->assertNotFound();
    $enrolled = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $enrolled->id]);
    $this->actingAs($enrolled)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('organizationSwitcher.options', 2)->where('administration.systemAccess', 'ready')->where('administration.canManageMembers', false));
    $this->put(route('organizations.activate', $first))->assertRedirect();
    $this->get(route('access-reviews.index', $first))->assertInertia(fn (AssertableInertia $page) => $page->where('administration.canManageMembers', true));
    $this->post(route('access-reviews.invite', $first), ['email' => 'guest@example.test', 'role' => 'Encoder'])->assertRedirect();
    $this->assertDatabaseHas('audit_events', ['organization_id' => $first->id, 'user_id' => $enrolled->id, 'action' => 'invitation.issued']);
    $this->put(route('organizations.activate', $second))->assertRedirect();
    $this->get(route('organizations.audit', $first))->assertNotFound();
    $this->post(route('access-reviews.invite', $first), ['email' => 'other@example.test', 'role' => 'Encoder'])->assertNotFound();
    $this->assertDatabaseCount('organization_invitations', 1);
    $this->get(route('organizations.audit', $second))->assertOk();
    DB::table('system_administrators')->where('user_id', $enrolled->id)->delete();
    $this->get(route('organizations.audit', $second))->assertNotFound()->assertSessionMissing('active_organization_id');
    expect($enrolled->organizations()->exists())->toBeFalse();
});
