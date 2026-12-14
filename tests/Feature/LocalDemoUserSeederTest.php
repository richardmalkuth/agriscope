<?php

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

test('demo accounts are only seeded in the local environment', function () {
    $this->seed(DatabaseSeeder::class);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('organizations', 0);
});

test('local seeding provides working credentials and scoped access across repeated runs', function () {
    app()->detectEnvironment(fn () => 'local');
    $disk = Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $alex = User::whereEmail('dfc_manager01@example.test')->firstOrFail();
    $sam = User::whereEmail('cbg_manager01@example.test')->firstOrFail();
    $daybreak = Organization::whereName('Daybreak Fruit Cooperative')->firstOrFail();
    $cloudbank = Organization::whereName('Cloudbank Growers')->firstOrFail();
    foreach ([$alex, $sam] as $user) {
        expect($user->hasVerifiedEmail())->toBeTrue()
            ->and(Hash::check(trim($disk->get("demo-logins/{$user->email}.txt")), $user->password))->toBeTrue();
    }
    $this->seed(DatabaseSeeder::class);
    expect($alex->fresh()->password)->toBe($alex->password)
        ->and($sam->fresh()->password)->toBe($sam->password);
    app()->detectEnvironment(fn () => 'testing');
    $this->assertDatabaseCount('organization_memberships', 9);
    $this->actingAs($alex)->put(route('organizations.activate', $daybreak))->assertRedirect();
    $this->get(route('organizations.audit', $daybreak))->assertOk();
    $this->put(route('organizations.activate', $cloudbank))->assertNotFound();
    $this->get(route('organizations.audit', $cloudbank))->assertNotFound();
    $this->actingAs($sam)->put(route('organizations.activate', $daybreak))->assertNotFound();
    $this->put(route('organizations.activate', $cloudbank))->assertRedirect();
    $this->get(route('organizations.audit', $cloudbank))->assertOk();
});

test('a preexisting login is never granted demo privileges', function () {
    app()->detectEnvironment(fn () => 'local');
    $disk = Storage::fake('local');
    $existing = User::factory()->create(['email' => 'dfc_manager01@example.test']);
    $this->seed(DatabaseSeeder::class);
    expect($existing->organizations()->count())->toBe(0)
        ->and($existing->fresh()->password)->toBe($existing->password);
    $disk->assertMissing("demo-logins/{$existing->email}.txt");
});
