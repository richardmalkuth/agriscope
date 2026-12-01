<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\OperationalSiteType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class LocalFeedbackDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }
        $previous = getPermissionsTeamId();
        try {
            DB::transaction(function () {
                $org = Organization::whereName('Cloudbank Growers')->lockForUpdate()->sole();
                $email = 'fern.buyer@example.test';
                if (User::whereEmail($email)->exists()) {
                    return;
                }
                $customer = $org->customers()->create(['name' => 'Fern Harbor Produce']);
                $grower = $org->growers()->create(['name' => 'Fern Harbor Demo Grower', 'code' => 'DEMO-FERN']);
                $site = $org->operationalSites()->create(['name' => 'Fern Harbor Demo Farm', 'code' => 'DEMO-FERN-01', 'grower_id' => $grower->id,
                    'operational_site_type_id' => OperationalSiteType::whereName('Farm')->sole()->id]);
                $customer->growers()->attach($grower, ['organization_id' => $org->id]);
                DB::table('customer_site_publications')->insert(['organization_id' => $org->id, 'customer_id' => $customer->id, 'grower_id' => $grower->id, 'operational_site_id' => $site->id]);
                $password = Str::random(32);
                $user = new User(['name' => 'Fern Buyer', 'email' => $email, 'password' => $password]);
                $user->email_verified_at = now();
                $user->save();
                $user->organizations()->attach($org, ['portal_only' => true]);
                setPermissionsTeamId($org->id);
                $user->assignRole(Customer::ADMINISTRATOR);
                DB::table('customer_users')->insert(['organization_id' => $org->id, 'customer_id' => $customer->id, 'user_id' => $user->id, 'role' => Customer::ADMINISTRATOR, 'site_ids' => '[]']);
                if (! Storage::disk('local')->put("demo-logins/{$email}.txt", $password.PHP_EOL, 'private')) {
                    throw new RuntimeException('Could not save local demo login.');
                }
            });
        } finally {
            setPermissionsTeamId($previous);
        }
    }
}
