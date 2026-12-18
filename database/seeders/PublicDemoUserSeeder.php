<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PublicDemoUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = ['sysadmin' => null, 'admin01' => 'Organization Administrator', 'manager01' => 'Manager', 'customer01' => Customer::ROLE];
        $passwords = [];
        foreach ($roles as $name => $role) {
            $email = $name.'@example.test';
            if (User::withTrashed()->where('email', $email)->exists()) {
                continue;
            }
            $password = config('demo.initial_passwords.'.$name);
            if (! is_string($password) || Str::length($password) < 16) {
                throw new RuntimeException("Configure a private password of at least 16 characters for {$name} before seeding.");
            }
            $passwords[$name] = $password;
        }

        $this->call(PublicDemoInitialDataSeeder::class);
        $organization = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
        $previousTeam = getPermissionsTeamId();
        try {
            setPermissionsTeamId($organization->id);
            DB::transaction(function () use ($roles, $passwords, $organization): void {
                foreach ($roles as $name => $role) {
                    if (! isset($passwords[$name])) {
                        continue;
                    }
                    $email = $name.'@example.test';
                    $user = new User(['name' => $name, 'email' => $email, 'password' => $passwords[$name]]);
                    $user->email_verified_at = now();
                    $user->save();
                    DB::table('registered_email_addresses')->insertOrIgnore(['fingerprint' => hash('sha256', $email)]);
                    if ($role === null) {
                        DB::table('system_administrators')->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

                        continue;
                    }
                    $portalOnly = $role === Customer::ROLE;
                    $user->organizations()->attach($organization, ['portal_only' => $portalOnly]);
                    $user->assignRole($role);
                    if ($portalOnly) {
                        $customer = $organization->customers()->orderBy('name')->orderBy('id')->firstOrFail();
                        DB::table('customer_users')->insert([
                            'organization_id' => $organization->id, 'customer_id' => $customer->id, 'user_id' => $user->id,
                            'role' => $role, 'site_ids' => '[]',
                        ]);
                    }
                }
            });
        } finally {
            setPermissionsTeamId($previousTeam);
        }
    }
}
