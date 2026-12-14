<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class LocalDemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $this->call([OrganizationSeeder::class, PublicDemoOrganizationSeeder::class]);
        $previousTeam = getPermissionsTeamId();

        try {
            $this->createUser('sysadmin', 'sysadmin@example.test', [], systemAdministrator: true);
            foreach (['demo' => 'AgriScope Demo', 'cbg' => 'Cloudbank Growers', 'dfc' => 'Daybreak Fruit Cooperative'] as $prefix => $organization) {
                foreach (['admin' => 'Organization Administrator', 'manager' => 'Manager', 'encoder' => 'Encoder', 'customer' => Customer::ROLE] as $suffix => $role) {
                    $name = "{$prefix}_{$suffix}01";
                    $this->createUser($name, "{$name}@example.test", [$organization => $role]);
                }
            }
        } finally {
            setPermissionsTeamId($previousTeam);
        }
    }

    /** @param array<string, string> $rolesByOrganization */
    private function createUser(string $name, string $email, array $rolesByOrganization, bool $systemAdministrator = false): void
    {
        DB::transaction(function () use ($name, $email, $rolesByOrganization, $systemAdministrator): void {
            if (User::withTrashed()->where('email', $email)->exists()) {
                return;
            }

            $password = Str::random(32);
            $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
            $user->email_verified_at = now();
            $user->save();

            if ($systemAdministrator) {
                DB::table('system_administrators')->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            }

            foreach ($rolesByOrganization as $organizationName => $role) {
                $organization = Organization::query()->where('name', $organizationName)->sole();
                $portalOnly = $role === Customer::ROLE;
                $user->organizations()->attach($organization, ['portal_only' => $portalOnly]);
                setPermissionsTeamId($organization->getKey());
                $user->unsetRelation('roles')->assignRole($role);
                if ($portalOnly) {
                    $customer = $organization->customers()->orderBy('name')->orderBy('id')->first()
                        ?? $organization->customers()->create(['name' => 'Willow Harbor Produce']);
                    DB::table('customer_users')->insert([
                        'organization_id' => $organization->id,
                        'customer_id' => $customer->id,
                        'user_id' => $user->id,
                        'role' => $role,
                        'site_ids' => '[]',
                    ]);
                }
            }

            if (! Storage::disk('local')->put("demo-logins/{$email}.txt", $password.PHP_EOL, 'private')) {
                throw new RuntimeException('Could not save the local demo password.');
            }
        });
    }
}
