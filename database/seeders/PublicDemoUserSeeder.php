<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\PublicDemoCredentials;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PublicDemoUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = ['sysadmin' => null, 'admin01' => 'Organization Administrator', 'manager01' => 'Manager', 'encoder01' => 'Encoder', 'customer01' => Customer::ROLE];
        $passwords = [];
        foreach ($roles as $name => $role) {
            $email = $name.'@example.test';
            if (User::withTrashed()->where('email', $email)->exists()) {
                continue;
            }
            $passwords[$name] = Str::random(32);
        }
        $ownerEmail = config('demo.owner_email');
        if ($passwords !== [] && (! is_string($ownerEmail) || ! filter_var($ownerEmail, FILTER_VALIDATE_EMAIL))) {
            throw new RuntimeException('Configure a valid PUBLIC_DEMO_OWNER_EMAIL before seeding initial accounts.');
        }
        $mailer = config()->string('mail.default');
        if ($passwords !== [] && ! in_array($mailer, ['brevo', 'resend'], true)) {
            throw new RuntimeException('Configure MAIL_MAILER=brevo or MAIL_MAILER=resend before seeding initial accounts.');
        }

        $this->call(PublicDemoInitialDataSeeder::class);
        $organization = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
        $previousTeam = getPermissionsTeamId();
        try {
            setPermissionsTeamId($organization->id);
            DB::transaction(function () use ($roles, $passwords, $organization, $ownerEmail, $mailer): void {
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
                if ($passwords !== []) {
                    try {
                        Notification::route('mail', $ownerEmail)->notifyNow(new PublicDemoCredentials($passwords, $mailer));
                    } catch (Throwable) {
                        throw new RuntimeException('Initial account credentials could not be emailed. Check the configured mail provider and retry seeding.');
                    }
                }
            });
        } finally {
            setPermissionsTeamId($previousTeam);
        }
    }
}
