<?php

use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('registration is limited per browser and a previously used email stays reserved', function () {
    config(['app.env' => 'production']);
    Organization::factory()->create(['demo_key' => Organization::PUBLIC_DEMO]);
    Notification::fake();
    $input = ['name' => 'Demo Visitor', 'email' => 'visitor@example.test', 'password' => 'password', 'password_confirmation' => 'password', 'demo_role' => 'Encoder'];
    $this->post(route('register.store'), $input)->assertSessionHasErrors('email');
    $device = $this->get(route('register'))->assertCookie('registration_device')->getCookie('registration_device', false);
    $this->withUnencryptedCookie('registration_device', $device->getValue())->post(route('register.store'), $input)->assertSessionHasNoErrors();
    $user = User::whereEmail($input['email'])->sole();
    $this->post(route('verification.send'))->assertSessionHasErrors('email');
    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    $this->post(route('logout'));

    $this->post(route('register.store'), array_replace($input, ['email' => 'second@example.test']))
        ->assertSessionHasErrors(['email' => 'This browser has already registered an account in the past 24 hours.']);
    $this->assertDatabaseMissing('users', ['email' => 'second@example.test']);
    $user->forceDelete();
    $this->travel(24)->hours();
    $this->post(route('register.store'), $input)
        ->assertSessionHasErrors(['email' => 'This email address has already been used to register.']);
});
