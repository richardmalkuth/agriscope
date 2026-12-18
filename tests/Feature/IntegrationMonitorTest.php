<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->organization = Organization::factory()->create(['enabled_workflows' => ['production', 'inspection']]);
    $this->manager = User::factory()->create();
    $this->encoder = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->organization);
    setPermissionsTeamId($this->organization->id);
    foreach ([[$this->manager, 'Manager'], [$this->encoder, 'Encoder']] as [$member, $role]) {
        $member->organizations()->attach($this->organization);
        $member->assignRole($role);
    }
    $this->actingAs($this->encoder)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->monitor = route('integration-monitor.index', $this->organization);
});

test('the monitor records workbook rejections and keeps another uploader’s errors private', function () {
    $week = now('Asia/Manila')->format('o-\WW');
    $this->post(route('production.upload.preview', [$this->organization, 'actual']), [
        'week' => $week, 'workbook' => UploadedFile::fake()->createWithContent('invalid-production.xls', 'invalid'),
    ])->assertSessionHasErrors('workbook');
    $this->actingAs($this->manager)->postJson(route('inspection-upload.preview', $this->organization), [
        'workbook' => UploadedFile::fake()->createWithContent('invalid-inspection.xls', 'invalid'),
    ])->assertUnprocessable();

    $this->actingAs($this->encoder)->get($this->monitor)->assertForbidden();
    $this->actingAs($this->manager)->get($this->monitor)->assertForbidden();
    $admin = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->organization, $admin);
    $this->actingAs($admin)->get($this->monitor)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('teamView', true)->has('runs.data', 2)
        ->where('runs.data.0.workflow', 'inspection')->where('runs.data.0.errors', [])
        ->where('runs.data.1.errorCount', 1)->where('runs.data.1.errors', []));
    $this->get($this->monitor.'?workflow=production&status=rejected')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('runs.data', 1)->where('runs.data.0.workflow', 'production'));
    $this->post(route('production.upload.preview', [$this->organization, 'actual']), [
        'week' => $week, 'workbook' => UploadedFile::fake()->createWithContent('invalid-admin.xls', 'invalid'),
    ])->assertSessionHasErrors('workbook');
    $this->get($this->monitor)->assertInertia(fn (AssertableInertia $page) => $page
        ->has('runs.data', 3)->where('runs.data.0.filename', 'invalid-admin.xls')->has('runs.data.0.errors', 1)
        ->where('runs.data.1.errors', [])->where('runs.data.2.errors', []));
});

test('a system administrator sees all summaries in the active organization and customers cannot open the monitor', function () {
    $other = Organization::factory()->create();
    foreach ([$this->organization, $other] as $organization) {
        DB::table('workbook_import_runs')->insert([
            'organization_id' => $organization->id, 'user_id' => $this->encoder->id, 'workflow' => 'production',
            'filename' => $organization->name.'.xlsx', 'status' => 'ready', 'created_at' => now(),
        ]);
    }
    DB::table('workbook_import_runs')->insert([
        'organization_id' => $this->organization->id, 'user_id' => $this->encoder->id, 'workflow' => 'inspection',
        'filename' => 'expired.xlsx', 'status' => 'ready', 'created_at' => now()->subDays(91),
    ]);

    $customer = User::factory()->create();
    $customer->organizations()->attach($this->organization, ['portal_only' => true]);
    $this->actingAs($customer)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->get($this->monitor)->assertForbidden();

    $admin = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $admin->id]);
    $this->actingAs($admin)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->get($this->monitor)->assertInertia(fn (AssertableInertia $page) => $page
        ->has('runs.data', 1)->where('runs.data.0.filename', $this->organization->name.'.xlsx'));
    $otherMonitor = route('integration-monitor.index', $other);
    $this->get($otherMonitor)->assertNotFound();
    $this->put(route('organizations.activate', $other))->assertRedirect();
    $this->get($otherMonitor)->assertInertia(fn (AssertableInertia $page) => $page
        ->has('runs.data', 1)->where('runs.data.0.filename', $other->name.'.xlsx'));
});
