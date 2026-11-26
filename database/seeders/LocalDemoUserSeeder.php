<?php

namespace Database\Seeders;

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

        $this->call(OrganizationSeeder::class);
        $previousTeam = getPermissionsTeamId();

        try {
            $this->createUser('sysadmin', 'sysadmin@example.test', [], systemAdministrator: true);
            $this->createUser('Mira Vale', 'mira.vale@example.test', ['Daybreak Fruit Cooperative' => 'Organization Administrator']);
            $this->createUser('Noel Reed', 'noel.reed@example.test', ['Cloudbank Growers' => 'Organization Administrator']);
            $this->createUser('Alex Rivera', 'alex.rivera@example.test', [
                'Daybreak Fruit Cooperative' => 'Operations Manager',
                'Cloudbank Growers' => 'Viewer',
            ]);
            $this->createUser('Sam Ortega', 'sam.ortega@example.test', [
                'Cloudbank Growers' => 'Operations Manager',
            ]);
        } finally {
            setPermissionsTeamId($previousTeam);
        }
    }

    /** @param array<string, string> $rolesByOrganization */
    private function createUser(string $name, string $email, array $rolesByOrganization, bool $systemAdministrator = false): void
    {
        DB::transaction(function () use ($name, $email, $rolesByOrganization, $systemAdministrator): void {
            if (User::query()->where('email', $email)->exists()) {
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
                $user->organizations()->attach($organization);
                setPermissionsTeamId($organization->getKey());
                $user->unsetRelation('roles')->assignRole($role);
            }

            if (! Storage::disk('local')->put("demo-logins/{$email}.txt", $password.PHP_EOL, 'private')) {
                throw new RuntimeException('Could not save the local demo password.');
            }
        });
    }
}
