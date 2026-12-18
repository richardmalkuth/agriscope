<?php

use App\Models\User;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile name and email changes are forbidden', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response->assertForbidden();

    expect($user->fresh()->name)->toBe($user->name);
    expect($user->fresh()->email)->toBe($user->email);
    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

test('email changes with different casing are forbidden', function () {
    $user = User::factory()->create();

    $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'Test@Example.com',
        ])
        ->assertForbidden();

    expect($user->fresh()->email)->toBe($user->email);

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('profile updates remain forbidden after 24 hours', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $this->patch(route('profile.update'), ['name' => 'Test User', 'email' => 'first@example.test'])->assertForbidden();
    $this->patch(route('profile.update'), ['name' => 'Test User', 'email' => 'second@example.test'])->assertForbidden();
    expect($user->fresh()->email)->toBe($user->email);
    $this->patch(route('profile.update'), ['name' => 'Updated Name', 'email' => $user->email])->assertForbidden();

    $this->travel(24)->hours();
    $this->patch(route('profile.update'), ['name' => 'Updated Name', 'email' => 'second@example.test'])->assertForbidden();
    expect($user->fresh()->email)->toBe($user->email);
    expect($user->fresh()->name)->toBe($user->name);
});

test('profile updates cannot change the email to another account address', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'Taken@Example.com',
        ]);

    $response->assertForbidden();
    expect($user->fresh()->email)->toBe($user->email);
});

test('a name-only profile update is forbidden and preserves email verification', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response->assertForbidden();

    expect($user->fresh()->name)->toBe($user->name);
    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

test('user cannot delete their account even with the correct password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response->assertForbidden();

    $this->assertAuthenticatedAs($user);
    expect($user->fresh())->not->toBeNull();
});

test('user cannot delete their account with an incorrect password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response->assertForbidden();

    expect($user->fresh())->not->toBeNull();
});
