<?php

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\PublicDemoUserSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

test('public initialization seeds only the fictional demo catalog and four private test accounts idempotently', function () {
    config(['demo.initial_passwords' => [
        'sysadmin' => 'sysadmin-test-password', 'admin01' => 'org-admin-test-password',
        'manager01' => 'manager-test-password', 'customer01' => 'customer-test-password',
    ]]);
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
    $this->assertDatabaseCount('users', 4);
    $admin = User::whereEmail('sysadmin@example.test')->sole();
    expect($admin->isSystemAdministrator())->toBeTrue()
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('sysadmin-test-password', $admin->password))->toBeTrue();
    setPermissionsTeamId($organization->id);
    foreach (['admin01' => 'Organization Administrator', 'manager01' => 'Manager', 'customer01' => 'Customer'] as $name => $role) {
        $user = User::whereEmail($name.'@example.test')->sole();
        expect($user->getRoleNames()->all())->toBe([$role])
            ->and($user->organizations()->sole()->id)->toBe($organization->id)
            ->and($user->demo_role)->toBeNull();
    }
    setPermissionsTeamId(null);
    expect(DB::table('customer_users')->sole()->organization_id)->toBe($organization->id);
    $this->seed(PublicDemoUserSeeder::class);
    $this->assertDatabaseCount('users', 4);
    $this->assertDatabaseCount('operational_sites', 112);
    $this->assertDatabaseCount('farm_facility_assignments', 61);
    expect($admin->fresh()->password)->toBe($admin->password);
});
