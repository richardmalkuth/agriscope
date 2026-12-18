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

test('farm production opens on the current Manila reporting week and can show a wider period', function () {
    $this->travelTo(new DateTimeImmutable('2027-01-01 02:00 Asia/Manila'));
    $record = [
        'organization_id' => $this->org->id, 'farm_id' => $this->farm->id,
        'commodity_id' => DB::table('commodities')->where('code', 'banana')->soleValue('id'),
        'iso_year' => 2026, 'product_specification_id' => $this->items[0]->id, 'grade' => 'A',
    ];
    DB::table('weekly_production_records')->insert([
        $record + ['iso_week' => 53, 'produced_boxes' => 20],
        $record + ['iso_week' => 52, 'produced_boxes' => 30],
    ]);

    $this->get(route('production.report.show', $this->org))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filters.year', 2026)->where('filters.week', 53)->where('filters.period', 13)
        ->where('filters.quarter', 4)->where('totalBoxes', '20'));
    $this->get(route('production.report.show', [$this->org, 'year' => 2026, 'period' => 13]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.week', null)->where('filters.quarter', 4)->where('totalBoxes', '50'));
});

test('an encoder can revise both current week quantities from the report and each change is audited', function () {
    $this->travelTo(new DateTimeImmutable('2027-01-01 02:00 Asia/Manila'));
    $this->org->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    setPermissionsTeamId($this->org->id);
    $this->user->syncRoles(['Encoder']);
    $item = $this->items[0];
    $record = ['organization_id' => $this->org->id, 'farm_id' => $this->farm->id, 'iso_year' => 2026, 'iso_week' => 53,
        'commodity_id' => DB::table('commodities')->where('code', 'banana')->soleValue('id'),
        'product_specification_id' => $item->id, 'grade' => $item->grade];
    DB::table('weekly_production_records')->insert($record + ['estimated_boxes' => 100, 'produced_boxes' => 90]);
    $url = route('production.report.quantity.update', $this->org);
    $edit = $this->selection + ['product_id' => $item->id, 'grade' => $item->grade, 'before_estimate' => '100', 'before_actual' => '90'];

    $this->get($this->report)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canEditQuantities', true)->where('report.rows.0.editable', true));
    $this->patch($url, array_replace($edit, ['before_actual' => '89', 'estimate' => '80', 'actual' => '0']))->assertSessionHasErrors('entries');
    $this->assertDatabaseHas('weekly_production_records', $record + ['estimated_boxes' => 100, 'produced_boxes' => 90]);
    $this->assertDatabaseMissing('audit_events', ['action' => 'production.estimate_confirmed']);

    $this->patch($url, $edit + ['estimate' => '80', 'actual' => '0'])->assertSessionHasNoErrors()->assertRedirect($this->report);
    $this->get($this->report)->assertInertia(fn (AssertableInertia $page) => $page->where('estimatedTotal', '80')->where('totalBoxes', '0'));
    $this->assertDatabaseHas('audit_events', ['action' => 'production.estimate_confirmed', 'user_id' => $this->user->id]);
    $this->assertDatabaseHas('audit_events', ['action' => 'production.week_confirmed', 'user_id' => $this->user->id]);
    $this->patch($url, array_replace($edit, ['before_estimate' => '80', 'before_actual' => '0', 'estimate' => '85']))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('weekly_production_records', $record + ['estimated_boxes' => 85, 'produced_boxes' => 0]);

    $largeEdit = array_replace($edit, ['before_estimate' => '85', 'before_actual' => '0', 'actual' => '101']);
    $this->patch($url, $largeEdit + ['estimate' => '95'])->assertSessionHasErrors([
        'actual' => 'Actual boxes can change by up to 100 boxes from the saved value. You entered a change of 101 boxes.',
    ]);
    $this->assertDatabaseHas('weekly_production_records', $record + ['estimated_boxes' => 85, 'produced_boxes' => 0]);
    $this->patch($url, array_replace($largeEdit, ['actual' => '100']))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('weekly_production_records', $record + ['estimated_boxes' => 85, 'produced_boxes' => 100]);

    $this->user->forceFill(['demo_role' => 'Encoder'])->save();
    $nextEdit = array_replace($largeEdit, ['before_actual' => '100', 'actual' => '110']);
    $this->patch($url, $nextEdit)->assertSessionHasErrors(['entries' => 'Demo accounts can save farm report quantity edits once per hour.']);
    $this->travel(60)->minutes();
    $this->patch($url, $nextEdit)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('weekly_production_records', $record + ['estimated_boxes' => 85, 'produced_boxes' => 110]);

    $this->farm->delete();
    $this->get($this->report)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canEditQuantities', false)->where('estimatedTotal', '85'));
    $this->patch($url, $edit + ['actual' => '50'])->assertNotFound();
    $this->farm->restore();

    $this->travelTo(new DateTimeImmutable('2027-01-04 00:00 Asia/Manila'));
    $this->get($this->report)->assertInertia(fn (AssertableInertia $page) => $page->where('canEditQuantities', false));
    $this->patch($url, $edit + ['actual' => '50'])->assertSessionHasErrors('entries');
});

test('report quantity edits enforce active organization and production entry permission', function () {
    $this->travelTo(new DateTimeImmutable('2027-01-01 02:00 Asia/Manila'));
    $foreign = Organization::factory()->create();
    $foreignFarm = OperationalSite::factory()->for($foreign)->create();
    $url = route('production.report.quantity.update', $this->org);
    $edit = $this->selection + ['product_id' => $this->items[0]->id, 'grade' => 'A', 'before_estimate' => null, 'before_actual' => null, 'actual' => '25'];

    $this->patch(route('production.report.quantity.update', $foreign), $edit)->assertNotFound();
    $this->patch($url, array_replace($edit, ['farm_id' => $foreignFarm->id]))->assertNotFound();
    $viewer = User::factory()->create();
    $viewer->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $viewer->givePermissionTo('production.view');
    $this->actingAs($viewer)->put(route('organizations.activate', $this->org))->assertRedirect();
    $this->patch($url, $edit)->assertForbidden();
    $this->assertDatabaseCount('weekly_production_records', 0);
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
