<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users with two factor enabled sign in directly and keep their enrollment', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false))->assertSessionMissing('login.id');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('administrators must complete two factor authentication before using production', function (string $role) {
    config(['app.env' => 'production', 'inertia.ssr.enabled' => false, 'services.turnstile.enabled' => true,
        'services.turnstile.site_key' => 'public-site-key', 'services.turnstile.secret_key' => 'server-secret',
        'services.turnstile.hostname' => 'agriscope.test']);
    Http::preventStrayRequests();
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true, 'action' => 'login', 'hostname' => 'agriscope.test'])]);
    $admin = User::factory()->withTwoFactor()->create();
    if ($role === 'system') {
        DB::table('system_administrators')->insert(['user_id' => $admin->id]);
    } else {
        app(ConfigureOrganizationRoles::class)->handle(Organization::factory()->create(), $admin);
    }
    $this->mock(TwoFactorAuthenticationProvider::class, function ($provider): void {
        $provider->shouldReceive('verify')->once()->with('secret', '123456')->andReturnTrue();
    });

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'wrong-password', 'turnstile_token' => 'first-token'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password', 'turnstile_token' => 'second-token'])
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $admin->id);
    $this->assertGuest();
    $this->post(route('two-factor.login.store'), ['code' => '123456'])->assertRedirect();
    $this->assertAuthenticatedAs($admin);
    $this->get(route('dashboard'))->assertOk();
    $this->delete(route('two-factor.disable'))->assertForbidden();
    Http::assertSentCount(2);
})->with(['system', 'organization']);

test('login renders Turnstile and validates a token for its expected action and hostname', function () {
    config(['inertia.ssr.enabled' => false, 'services.turnstile.enabled' => true, 'services.turnstile.site_key' => 'public-site-key',
        'services.turnstile.secret_key' => 'server-secret', 'services.turnstile.hostname' => 'agriscope.test']);
    $user = User::factory()->create();
    Http::preventStrayRequests();
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::sequence()
        ->push(['success' => false, 'error-codes' => ['timeout-or-duplicate']])
        ->push(['success' => true, 'action' => 'register', 'hostname' => 'agriscope.test'])
        ->push(['success' => true, 'action' => 'login', 'hostname' => 'other.example'])
        ->push(['success' => true, 'action' => 'login', 'hostname' => 'agriscope.test'])]);

    $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('turnstileRequired', true)->where('turnstileSiteKey', 'public-site-key')->missing('turnstileSecretKey'));
    $credentials = ['email' => $user->email, 'password' => 'password'];
    $this->post(route('login.store'), $credentials)->assertSessionHasErrors('turnstile_token');
    Http::assertNothingSent();
    foreach (['expired-token', 'registration-token', 'other-host-token'] as $token) {
        $this->post(route('login.store'), $credentials + ['turnstile_token' => $token])->assertSessionHasErrors('turnstile_token');
        $this->assertGuest();
    }
    $this->post(route('login.store'), $credentials + ['turnstile_token' => 'login-token'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);
    Http::assertSent(fn ($request): bool => $request['response'] === 'login-token' && $request['secret'] === 'server-secret');
});

test('login stays blocked when required Turnstile verification is unavailable', function () {
    config(['services.turnstile.enabled' => true, 'services.turnstile.site_key' => 'public-site-key',
        'services.turnstile.secret_key' => 'server-secret', 'services.turnstile.hostname' => 'agriscope.test']);
    Http::preventStrayRequests();
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::failedConnection()]);
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'turnstile_token' => 'valid-looking-token'])
        ->assertSessionHasErrors(['turnstile_token' => 'The sign-in security check is temporarily unavailable. Try again shortly.']);
    $this->assertGuest();
});

test('an unenrolled production organization administrator is directed to two factor setup', function () {
    config(['app.env' => 'production']);
    $admin = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle(Organization::factory()->create(), $admin);

    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))->assertOk();
});

test('turning off two factor preserves administrator authorization and disables authenticator challenges', function (bool $enrolled) {
    config(['app.env' => 'production', 'fortify.two_factor_enabled' => false,
        'inertia.ssr.enabled' => false, 'services.turnstile.enabled' => true,
        'services.turnstile.site_key' => 'public-site-key', 'services.turnstile.secret_key' => 'server-secret',
        'services.turnstile.hostname' => 'agriscope.test']);
    Http::preventStrayRequests();
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true, 'action' => 'login', 'hostname' => 'agriscope.test'])]);
    $admin = $enrolled ? User::factory()->withTwoFactor()->create() : User::factory()->create();
    DB::table('system_administrators')->insert(['user_id' => $admin->id]);
    $organization = Organization::factory()->create();
    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password', 'turnstile_token' => 'valid-token'])
        ->assertRedirect(route('dashboard', absolute: false))->assertSessionMissing('login.id');
    $this->assertAuthenticatedAs($admin);
    $this->get(route('platform.users.index'))->assertOk();
    $this->put(route('organizations.activate', $organization))->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('administration.systemAccess', 'ready'));
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canManageTwoFactor', false));
    $this->post(route('two-factor.enable'))->assertNotFound();
    expect($admin->fresh()->requiresSensitiveActionCode())->toBeFalse()
        ->and($admin->fresh()->hasEnabledTwoFactorAuthentication())->toBe($enrolled);
    $this->actingAs(User::factory()->create())->get(route('platform.users.index'))->assertForbidden();
})->with([true, false]);

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    config(['services.turnstile.enabled' => true]);
    Http::fake();
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
    Http::assertNothingSent();
});
