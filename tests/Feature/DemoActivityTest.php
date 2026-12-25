<?php

use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\ProductSpecification;
use Database\Seeders\PublicDemoInitialDataSeeder;
use Illuminate\Support\Facades\DB;

test('daily demo imports are isolated, idempotent and publish only after the late week', function () {
    $this->travelTo(new DateTimeImmutable('2027-01-01 16:00 Asia/Manila'));
    $foreign = Organization::factory()->create(['name' => 'AgriScope Demo']);
    $this->artisan('demo:activity estimate')->assertSuccessful();
    $this->assertDatabaseCount('demo_activity_runs', 0);
    $this->seed(PublicDemoInitialDataSeeder::class);
    $demo = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $this->artisan('demo:activity estimate')->assertSuccessful();
    $this->assertDatabaseHas('weekly_production_records', ['organization_id' => $demo->id, 'iso_year' => 2027, 'iso_week' => 1]);
    $this->travelTo(new DateTimeImmutable('2027-01-04 18:00 Asia/Manila'));
    foreach (['actual', 'inspection'] as $activity) {
        $this->artisan("demo:activity {$activity}")->assertSuccessful();
        $this->artisan("demo:activity {$activity}")->assertSuccessful();
    }
    $this->assertDatabaseCount('inspection_boxes', 100);
    $this->assertDatabaseCount('workbook_import_runs', 3);
    $this->assertDatabaseCount('demo_activity_runs', 3);
    $this->assertDatabaseMissing('production_batches', ['organization_id' => $foreign->id]);
    $this->assertDatabaseMissing('inspection_boxes', ['organization_id' => $foreign->id]);
    $this->assertDatabaseHas('production_batches', ['organization_id' => $demo->id, 'production_date' => '2027-01-04']);
    expect(DB::table('inspection_boxes')->pluck('box_code')->every(fn ($code) => substr($code, 5, 5) === '01041'))->toBeTrue();
    $this->travelTo(new DateTimeImmutable('2027-01-11 00:15 Asia/Manila'));
    $this->artisan('demo:activity close')->assertSuccessful();
    $this->assertDatabaseCount('inspection_weekly_publications', 0);
    expect(DB::table('production_batches')->distinct()->count('farm_id'))->toBe(61);
    $this->travelTo(new DateTimeImmutable('2027-01-18 00:15 Asia/Manila'));
    $this->artisan('demo:activity close')->assertSuccessful();
    $this->assertDatabaseHas('inspection_weekly_publications', ['organization_id' => $demo->id, 'reporting_week' => '2027-W01']);
});

test('the one time demo reset and eight week history are safe to resume', function () {
    $this->travelTo(new DateTimeImmutable('2027-01-12 16:00 Asia/Manila'));
    $this->seed(PublicDemoInitialDataSeeder::class);
    $demo = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $foreign = Organization::factory()->create();
    foreach ([$demo, $foreign] as $org) {
        $site = OperationalSite::factory()->for($org)->create();
        $product = ProductSpecification::factory()->for($org)->create();
        DB::table('weekly_production_records')->insert(['organization_id' => $org->id, 'farm_id' => $site->id, 'product_specification_id' => $product->id, 'grade' => $product->grade, 'commodity_id' => DB::table('commodities')->where('code', 'banana')->soleValue('id'), 'iso_year' => 2025, 'iso_week' => 1, 'estimated_boxes' => 11, 'produced_boxes' => 8]);
    }
    $this->artisan('demo:activity backfill --reset-production')->assertSuccessful();
    $this->assertDatabaseHas('weekly_production_records', ['organization_id' => $foreign->id, 'estimated_boxes' => 11, 'produced_boxes' => 8]);
    $this->assertDatabaseMissing('weekly_production_records', ['organization_id' => $demo->id, 'iso_year' => 2025]);
    $this->assertDatabaseCount('inspection_boxes', 4000);
    expect(DB::table('weekly_production_records')->where('organization_id', $demo->id)->distinct()->count('iso_week'))->toBe(8);
    $this->assertDatabaseMissing('inspection_weekly_publications', ['reporting_week' => '2027-W01']);
    $this->assertDatabaseHas('inspection_weekly_publications', ['organization_id' => $demo->id, 'reporting_week' => '2026-W53']);
    $this->artisan('demo:activity backfill --reset-production')->assertSuccessful();
    $this->assertDatabaseCount('inspection_boxes', 4000);
    $this->assertDatabaseCount('demo_activity_runs', 97);
});
