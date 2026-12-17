<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['production']]);
    $this->user = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $this->user);
    $this->farm = OperationalSite::factory()->for($this->org)->create();
    $this->items = ProductSpecification::factory()->count(2)->for($this->org)->sequence(['brand' => '=demo', 'grade' => 'A'], ['brand' => 'Demo B', 'grade' => 'B'])->create();
    $this->selection = ['farm_id' => $this->farm->id, 'year' => 2026, 'week' => 53];
    $this->report = route('production.report.show', ['organizationId' => $this->org->id] + $this->selection);
    $this->download = route('production.report.download', $this->org);
    $this->actingAs($this->user)->put(route('organizations.activate', $this->org))->assertRedirect();
});

test('weekly farm report screen and immediate CSV match history after a confirmed correction', function () {
    $record = ['organization_id' => $this->org->id, 'farm_id' => $this->farm->id, 'iso_year' => 2026, 'iso_week' => 53, 'commodity_id' => DB::table('commodities')->where('code', 'banana')->soleValue('id')];
    foreach ($this->items as $i => $item) {
        DB::table('weekly_production_records')->insert($record + [
            'product_specification_id' => $item->id, 'grade' => $item->grade,
            'produced_boxes' => $i === 0 ? 100 : 40, 'estimated_boxes' => $i === 0 ? 100 : 80,
        ]);
    }
    $unrelated = ['product_specification_id' => $this->items[0]->id, 'grade' => 'A', 'produced_boxes' => 900];
    DB::table('weekly_production_records')->insert(array_replace($record, ['iso_week' => 52]) + $unrelated);
    $otherFarm = OperationalSite::factory()->for($this->org)->create();
    DB::table('weekly_production_records')->insert(array_replace($record, ['farm_id' => $otherFarm->id]) + $unrelated);
    $this->get($this->report)->assertInertia(fn (AssertableInertia $p) => $p->component('weekly-farm-report')->where('report.total', '140')->where('report.start', '2026-12-28')->where('report.end', '2027-01-03')->has('report.rows', 2));
    $before = $this->post($this->download, $this->selection);
    $before->assertDownload("farm-{$this->farm->id}-2026-W53-production.csv");
    expect($before->streamedContent())->toContain('140');
    $preview = $this->post(route('production.entry.preview', $this->org), $this->selection + ['boxes' => [$this->items[0]->id => '120']])->assertSessionHasNoErrors();
    $this->post(route('production.entry.confirm', [$this->org, basename($preview->headers->get('Location'))]))->assertRedirect();
    $this->get($this->report)->assertInertia(fn (AssertableInertia $p) => $p->where('report.total', '160')->where('report.rows.0.boxes', '120')->where('report.rows.1.boxes', '40'));
    $this->get(route('production.history', ['organizationId' => $this->org->id] + $this->selection))->assertInertia(fn (AssertableInertia $p) => $p->where('totalBoxes', '160'));
    $csv = $this->post($this->download, $this->selection)->streamedContent();
    $lines = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\r\n", trim($csv)));
    expect($lines)->toHaveCount(4)
        ->and(array_slice($lines[0], 11))->toBe(['Produced boxes', 'Estimated boxes', 'Variance', 'Target attainment'])
        ->and(array_slice($lines[1], 8))->toBe(["'=demo", 'HP 6 / 13 kg', 'A', '120', '100', '20', '120%'])
        ->and(array_slice($lines[3], 11))->toBe(['160', '180', '-20', '88.9%']);
});

test('farm csv distinguishes a zero target from missing production quantities', function () {
    $record = [
        'organization_id' => $this->org->id, 'farm_id' => $this->farm->id,
        'iso_year' => 2026, 'iso_week' => 53, 'commodity_id' => DB::table('commodities')->where('code', 'banana')->soleValue('id'),
    ];
    DB::table('weekly_production_records')->insert([
        $record + ['product_specification_id' => $this->items[0]->id, 'grade' => 'A', 'estimated_boxes' => 0, 'produced_boxes' => 5],
        $record + ['product_specification_id' => $this->items[1]->id, 'grade' => 'B', 'estimated_boxes' => 10, 'produced_boxes' => null],
    ]);
    $csv = $this->post($this->download, $this->selection)->assertDownload()->streamedContent();
    $lines = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\r\n", trim($csv)));
    expect(array_slice($lines[1], 11))->toBe(['5', '0', '5', 'No positive target'])
        ->and(array_slice($lines[2], 11))->toBe(['', '10', '', 'Incomplete'])
        ->and(array_slice($lines[3], 11))->toBe(['5', '10', '', 'Incomplete']);
});

test('downloads challenge enrolled users on each request and never record a failed challenge as an export', function () {
    $secrets = User::factory()->withTwoFactor()->make();
    $this->user->two_factor_secret = $secrets->two_factor_secret;
    $this->user->two_factor_confirmed_at = now();
    $this->user->save();
    $this->mock(TwoFactorAuthenticationProvider::class, function ($mock) {
        $mock->shouldReceive('verify')->once()->with('secret', '000000')->andReturnFalse();
        $mock->shouldReceive('verify')->once()->with('secret', '123456')->andReturnTrue();
    });
    $this->get($this->report)->assertInertia(fn (AssertableInertia $p) => $p->where('requiresCode', true));
    $this->post($this->download, $this->selection + ['authenticator_code' => '000000'])->assertSessionHasErrors('authenticator_code');
    $this->assertDatabaseMissing('audit_events', ['action' => 'production.weekly_report_exported']);
    $this->post($this->download, $this->selection + ['authenticator_code' => '123456'])->assertDownload();
    $this->post($this->download, $this->selection)->assertSessionHasErrors('authenticator_code');
    expect(DB::table('audit_events')->where('action', 'production.weekly_report_exported')->count())->toBe(1);
});

test('farm report and download enforce tenant farm workflow and staff permission boundaries', function () {
    $foreign = Organization::factory()->create();
    $foreignFarm = OperationalSite::factory()->for($foreign)->create();
    $bad = array_replace($this->selection, ['farm_id' => $foreignFarm->id]);
    $this->get(route('production.report.show', ['organizationId' => $this->org->id] + $bad))->assertNotFound();
    $this->post($this->download, $bad)->assertNotFound();
    $this->post(route('production.report.download', $foreign), $this->selection)->assertNotFound();
    $this->post($this->download, array_replace($this->selection, ['year' => 2025]))->assertSessionHasErrors('week');
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->get($this->report)->assertForbidden();
    $this->post($this->download, $this->selection)->assertForbidden();
    $this->org->forceFill(['enabled_workflows' => ['production']])->save();
    $viewer = User::factory()->create();
    $viewer->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $viewer->assignRole('Encoder');
    $this->actingAs($viewer)->put(route('organizations.activate', $this->org));
    $this->get($this->report)->assertInertia(fn (AssertableInertia $p) => $p->where('canExport', false)->where('report.total', null));
    $this->post($this->download, $this->selection)->assertForbidden();
    $viewer->organizations()->updateExistingPivot($this->org, ['portal_only' => true]);
    setPermissionsTeamId($this->org->id);
    $viewer->givePermissionTo('production.export');
    $this->get($this->report)->assertForbidden();
    $this->post($this->download, $this->selection)->assertForbidden();
});
