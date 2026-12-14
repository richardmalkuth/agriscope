<?php

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

test('a system administrator can inspect organization roles, inherited permissions and direct grants', function () {
    $this->seed(OrganizationSeeder::class);
    $operator = User::factory()->withTwoFactor()->create(['name' => 'B Operator']);
    DB::table('system_administrators')->insert(['user_id' => $operator->id]);
    $subject = User::factory()->create(['name' => 'A Member']);
    $cloud = Organization::whereName('Cloudbank Growers')->sole();
    $daybreak = Organization::whereName('Daybreak Fruit Cooperative')->sole();
    $subject->organizations()->attach([$cloud->id, $daybreak->id]);
    setPermissionsTeamId($daybreak->id);
    $subject->assignRole('Manager');
    setPermissionsTeamId($cloud->id);
    $subject->unsetRelation('roles')->assignRole('Encoder');
    $subject->givePermissionTo('audit.view');
    setPermissionsTeamId(null);

    $this->actingAs($operator)->get(route('platform.users.index'))->assertInertia(fn (AssertableInertia $p) => $p
        ->where('users.0.name', 'A Member')->where('users.0.organizations.0.roles', ['Encoder'])
        ->where('users.0.organizations.1.roles', ['Manager'])->where('users.1.systemActive', true)
        ->has('users.1.organizations', 0)->missing('users.0.two_factor_secret'));
    $this->get(route('platform.users.show', $subject))->assertInertia(fn (AssertableInertia $p) => $p
        ->where('account.email', $subject->email)->missing('account.password')->missing('account.two_factor_recovery_codes')
        ->where('organizations.0.name', $cloud->name)->where('organizations.0.direct', ['audit.view'])
        ->has('organizations.0.roles.0.permissions', 5)->where('organizations.1.name', $daybreak->name)
        ->where('organizations.1.roles.0.permissions', ['audit.view', 'customer-feedback.respond', 'customer-feedback.view', 'inspection.manage-tasks', 'inspection.upload', 'inspection.view', 'inspection.work', 'production.enter', 'production.export', 'production.view'])->has('organizations.1.direct', 0));
    $this->get(route('platform.users.show', $operator))->assertInertia(fn (AssertableInertia $p) => $p
        ->where('account.systemAdministrator', true)->where('account.twoFactor', true)->has('organizations', 0));
});

test('directory routes enforce verified system administration with confirmed two-factor authentication', function () {
    $this->seed(OrganizationSeeder::class);
    $org = Organization::firstOrFail();
    $member = User::factory()->withTwoFactor()->create();
    $member->organizations()->attach($org);
    setPermissionsTeamId($org->id);
    $member->assignRole('Organization Administrator');
    setPermissionsTeamId(null);
    $urls = [route('platform.users.index'), route('platform.users.show', $member)];
    foreach ($urls as $url) {
        $this->get($url)->assertRedirect(route('login'));
    }
    $this->actingAs($member)->put(route('organizations.activate', $org));
    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
    $operator = User::factory()->unverified()->create();
    DB::table('system_administrators')->insert(['user_id' => $operator->id]);
    $this->actingAs($operator);
    foreach ($urls as $url) {
        $this->get($url)->assertRedirect(route('verification.notice'));
    }
    $operator->markEmailAsVerified();
    foreach ($urls as $url) {
        $this->get($url)->assertRedirect(route('security.edit'));
    }
});

test('only an active system administrator can disable another user', function () {
    $operator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $operator->id]);
    $member = User::factory()->create();
    $url = route('platform.users.disable', $member);
    $this->delete($url)->assertRedirect(route('login'));
    $this->actingAs($member)->delete($url)->assertForbidden();
    $this->actingAs($operator)->delete(route('platform.users.disable', $operator))->assertForbidden();
    $this->delete($url)->assertRedirect();
    $this->delete($url)->assertRedirect();
    $this->assertSoftDeleted($member);
    $this->get(route('platform.users.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('users', fn ($users) => collect($users)->contains(fn ($row) => $row['id'] === $member->id && $row['disabled'])));
    $this->get(route('platform.users.show', $member))->assertOk();
});

test('disabling blocks login and existing sessions until a system administrator restores the account', function () {
    $operator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $operator->id]);
    $member = User::factory()->create();
    $login = ['email' => $member->email, 'password' => 'password'];
    $sessionKey = auth()->guard('web')->getName();
    $this->post(route('login.store'), $login)->assertSessionHas($sessionKey, $member->id);
    $this->actingAs($operator)->delete(route('platform.users.disable', $member))->assertRedirect();
    auth()->forgetGuards();
    $this->withSession([$sessionKey => $member->id])->get(route('dashboard'))->assertRedirect(route('login'));
    $this->post(route('login.store'), $login)->assertSessionHasErrors('email');
    $this->assertGuest();

    $enable = route('platform.users.enable', $member);
    $this->put($enable)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->withTwoFactor()->create())->put($enable)->assertForbidden();
    $this->assertSoftDeleted($member);
    $this->actingAs($operator)->put($enable)->assertRedirect();
    $this->put($enable)->assertRedirect();
    $this->assertNotSoftDeleted($member);
    $this->get(route('platform.users.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('users', fn ($users) => collect($users)->contains(fn ($row) => $row['id'] === $member->id && ! $row['disabled'])));
    $this->post(route('logout'));
    $this->post(route('login.store'), $login)->assertSessionHas($sessionKey, $member->id);
});
