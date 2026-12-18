<?php

use App\Models\Organization;
use App\Models\User;
use App\Notifications\PublicDemoCredentials;
use Database\Seeders\PublicDemoUserSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('public initialization seeds only the fictional demo catalog and five private test accounts idempotently', function (string $mailer) {
    config(['demo.owner_email' => 'owner@example.test', 'mail.default' => $mailer]);
    Notification::fake();
    $this->seed(PublicDemoUserSeeder::class);
    $organization = Organization::sole();
    expect($organization->isPublicDemo())->toBeTrue();
    $this->assertDatabaseCount('growers', 34);
    $this->assertDatabaseCount('operational_sites', 112);
    $this->assertDatabaseCount('farm_facility_assignments', 61);
    $this->assertDatabaseCount('sub_farms', 10);
    $this->assertDatabaseCount('customers', 15);
    $this->assertDatabaseCount('product_specifications', 49);
    $this->assertDatabaseCount('customer_product_specifications', 90);
    $this->assertDatabaseCount('users', 5);
    $admin = User::whereEmail('sysadmin@example.test')->sole();
    expect($admin->isSystemAdministrator())->toBeTrue()
        ->and($admin->hasVerifiedEmail())->toBeTrue();
    setPermissionsTeamId($organization->id);
    foreach (['admin01' => 'Organization Administrator', 'manager01' => 'Manager', 'encoder01' => 'Encoder', 'customer01' => 'Customer'] as $name => $role) {
        $user = User::whereEmail($name.'@example.test')->sole();
        expect($user->getRoleNames()->all())->toBe([$role])
            ->and($user->organizations()->sole()->id)->toBe($organization->id)
            ->and($user->demo_role)->toBeNull();
    }
    setPermissionsTeamId(null);
    expect(DB::table('customer_users')->sole()->organization_id)->toBe($organization->id);
    $this->seed(PublicDemoUserSeeder::class);
    $this->assertDatabaseCount('users', 5);
    $this->assertDatabaseCount('operational_sites', 112);
    $this->assertDatabaseCount('farm_facility_assignments', 61);
    expect($admin->fresh()->password)->toBe($admin->password);
    Notification::assertSentOnDemand(PublicDemoCredentials::class, function (PublicDemoCredentials $notification, array $channels, AnonymousNotifiable $notifiable) use ($mailer): bool {
        expect($notifiable->routes['mail'])->toBe('owner@example.test');
        expect(array_keys($notification->passwords))->toBe(['sysadmin', 'admin01', 'manager01', 'encoder01', 'customer01']);
        expect(array_unique($notification->passwords))->toHaveCount(5);
        foreach ($notification->passwords as $name => $password) {
            expect(strlen($password))->toBe(32);
            expect(Hash::check($password, User::whereEmail($name.'@example.test')->sole()->password))->toBeTrue();
        }
        expect($notification->toMail($notifiable)->mailer)->toBe($mailer);

        return true;
    });
    Notification::assertSentOnDemandOnce(PublicDemoCredentials::class);
})->with(['brevo', 'resend']);

test('public initialization adds only the encoder to a deployment with the original four accounts', function () {
    config(['demo.owner_email' => 'owner@example.test', 'mail.default' => 'brevo']);
    Notification::fake();
    $existing = collect(['sysadmin', 'admin01', 'manager01', 'customer01'])->mapWithKeys(function (string $name): array {
        $user = User::factory()->create(['name' => $name, 'email' => $name.'@example.test']);

        return [$user->id => $user->password];
    });

    $this->seed(PublicDemoUserSeeder::class);

    $this->assertDatabaseCount('users', 5);
    foreach ($existing as $userId => $password) {
        expect(User::findOrFail($userId)->password)->toBe($password);
    }
    $encoder = User::whereEmail('encoder01@example.test')->sole();
    $organization = Organization::sole();
    setPermissionsTeamId($organization->id);
    expect($encoder->getRoleNames()->all())->toBe(['Encoder'])
        ->and($encoder->organizations()->sole()->id)->toBe($organization->id)
        ->and($encoder->demo_role)->toBeNull();
    setPermissionsTeamId(null);
    Notification::assertSentOnDemand(PublicDemoCredentials::class, function (PublicDemoCredentials $notification) use ($encoder): bool {
        expect(array_keys($notification->passwords))->toBe(['encoder01']);
        expect(Hash::check($notification->passwords['encoder01'], $encoder->password))->toBeTrue();

        return true;
    });
});

test('public initialization requires a valid private owner email before creating accounts', function () {
    config(['demo.owner_email' => null]);
    Notification::fake();

    expect(fn () => $this->seed(PublicDemoUserSeeder::class))->toThrow(RuntimeException::class, 'Configure a valid PUBLIC_DEMO_OWNER_EMAIL');

    $this->assertDatabaseCount('users', 0);
    Notification::assertNothingSent();
});

test('public initialization rolls back new accounts when sending credentials fails', function () {
    config(['demo.owner_email' => 'owner@example.test', 'mail.default' => 'brevo']);
    Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('Delivery failed'));

    expect(fn () => $this->seed(PublicDemoUserSeeder::class))->toThrow(RuntimeException::class, 'Initial account credentials could not be emailed');

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('system_administrators', 0);
    $this->assertDatabaseCount('registered_email_addresses', 0);
});

test('public initialization refuses mailers that could discard or log account credentials', function (string $mailer) {
    config(['demo.owner_email' => 'owner@example.test', 'mail.default' => $mailer]);
    Notification::fake();

    expect(fn () => $this->seed(PublicDemoUserSeeder::class))->toThrow(RuntimeException::class, 'Configure MAIL_MAILER=brevo or MAIL_MAILER=resend');

    $this->assertDatabaseCount('users', 0);
    Notification::assertNothingSent();
})->with(['log', 'array', 'failover']);
