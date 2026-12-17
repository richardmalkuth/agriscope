<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->travelTo(new DateTimeImmutable('2027-01-08 12:00 Asia/Manila'));
    $this->organization = Organization::factory()->create(['enabled_workflows' => ['production']]);
    $this->actor = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->organization, $this->actor);
    $this->actingAs($this->actor)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->firstFarm = OperationalSite::factory()->for($this->organization)->create();
    $this->secondFarm = OperationalSite::factory()->for($this->organization)->create();
    $this->product = ProductSpecification::factory()->for($this->organization)->create();
    $this->week = '2026-W53';
    $this->downloadWorkbook = function (array $query = []): UploadedFile {
        $response = $this->get(route('production.workbook.download', ['organizationId' => $this->organization->id, 'week' => $this->week] + $query))->assertDownload();
        $file = UploadedFile::fake()->create('production.xlsx');
        file_put_contents($file->getPathname(), $response->streamedContent());

        return $file;
    };
    $this->editWorkbook = function (UploadedFile $file, array $values): void {
        $book = (new Reader)->load($file->getPathname());
        foreach ($values as $cell => $value) {
            $book->getSheet(0)->setCellValue($cell, $value);
        }
        (new Xlsx($book))->save($file->getPathname());
        $book->disconnectWorksheets();
    };
});

test('staff preview and confirm multiple farms atomically and blank cells preserve quantities', function () {
    $file = ($this->downloadWorkbook)();
    $book = (new Reader)->load($file->getPathname());
    $sheet = $book->getSheet(0);
    expect($book->getSheetCount())->toBe(1)
        ->and($sheet->getCell('A2')->getValue())->toContain($this->firstFarm->name)
        ->and($sheet->getCell('B1')->getValue())->toContain($this->product->brand)
        ->and($sheet->getProtection()->getSheet())->toBeTrue()
        ->and($sheet->getStyle('B2')->getProtection()->getLocked())->toBe(Protection::PROTECTION_UNPROTECTED);
    $book->disconnectWorksheets();
    ($this->editWorkbook)($file, ['B2' => 42, 'B3' => 0]);
    $preview = route('production.workbook.preview', $this->organization);
    $response = $this->post($preview, ['week' => $this->week, 'workbook' => $file])->assertSessionHasNoErrors()->assertRedirect();
    $review = $response->headers->get('Location');
    parse_str(parse_url($review, PHP_URL_QUERY), $query);
    $this->get($review)->assertInertia(fn (AssertableInertia $page) => $page
        ->has('draft.groups', 2)->where('draft.groups.1.changes.0.after', '0'));
    $this->assertDatabaseCount('weekly_production_records', 0);
    $this->assertDatabaseHas('workbook_import_runs', ['workflow' => 'production', 'status' => 'ready', 'entries' => 2]);
    $confirm = route('production.workbook.confirm', [$this->organization, $query['preview']]);
    $this->post($confirm)->assertRedirect();
    $this->assertDatabaseHas('workbook_import_runs', ['workflow' => 'production', 'status' => 'confirmed', 'entries' => 2]);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->firstFarm->id, 'produced_boxes' => 42]);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->secondFarm->id, 'produced_boxes' => 0]);
    $this->post($confirm)->assertNotFound();

    $revision = ($this->downloadWorkbook)();
    ($this->editWorkbook)($revision, ['B3' => 10]);
    $response = $this->post($preview, ['week' => $this->week, 'workbook' => $revision])->assertSessionHasNoErrors()->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    $this->post(route('production.workbook.confirm', [$this->organization, $query['preview']]))->assertRedirect();
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->firstFarm->id, 'produced_boxes' => 42]);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->secondFarm->id, 'produced_boxes' => 10]);
});

test('demo samples are prefilled and locked and uploads check workbook cells and allowed weeks', function () {
    $this->get(route('production.workbook.download', ['organizationId' => $this->organization->id, 'week' => $this->week, 'sample' => 1]))->assertNotFound();
    $this->organization->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    $this->get(route('production.workbook.show', $this->organization))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canDownloadSample', true));
    $this->get(route('production.workbook.download', ['organizationId' => $this->organization->id, 'week' => $this->week]))->assertNotFound();
    $file = ($this->downloadWorkbook)(['sample' => 1]);
    $book = (new Reader)->load($file->getPathname());
    $sheet = $book->getSheet(0);
    expect($sheet->getProtection()->getSheet())->toBeTrue()
        ->and($sheet->getStyle('B2')->getProtection()->getLocked())->not->toBe(Protection::PROTECTION_UNPROTECTED)
        ->and($sheet->getCell('B2')->getValue())->toBeInt();
    $book->disconnectWorksheets();
    $preview = route('production.workbook.preview', $this->organization);
    $this->post($preview, ['week' => '2026-W52', 'workbook' => $file])->assertSessionHasErrors('week');
    $this->post($preview, ['week' => '2027-W01', 'workbook' => $file])->assertSessionHasErrors('workbook');
    ($this->editWorkbook)($file, ['B2' => '=1+2', 'B3' => -1]);
    $this->post($preview, ['week' => $this->week, 'workbook' => $file])->assertSessionHasErrors([
        'workbook.0' => 'B2: Enter a non-negative whole number of boxes or leave the cell blank.',
        'workbook.1' => 'B3: Enter a non-negative whole number of boxes or leave the cell blank.',
    ]);
    $this->assertDatabaseCount('weekly_production_records', 0);

    $administrator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $administrator->id]);
    $this->actingAs($administrator)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->get(route('production.workbook.download', ['organizationId' => $this->organization->id, 'week' => '2026-W52']))->assertNotFound();
    $this->get(route('production.workbook.download', ['organizationId' => $this->organization->id, 'week' => '2026-W52', 'sample' => 1]))->assertDownload();
    $this->get(route('production.workbook.download', ['organizationId' => $this->organization->id, 'week' => '2027-W02', 'sample' => 1]))->assertSessionHasErrors('week');
});

test('confirmation rolls back all farms when a later farm changed and expires when the upload window closes', function () {
    $file = ($this->downloadWorkbook)();
    ($this->editWorkbook)($file, ['B2' => 12, 'B3' => 22]);
    $response = $this->post(route('production.workbook.preview', $this->organization), ['week' => $this->week, 'workbook' => $file])
        ->assertSessionHasNoErrors()->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    $confirm = route('production.workbook.confirm', [$this->organization, $query['preview']]);

    DB::table('weekly_production_records')->insert([
        'organization_id' => $this->organization->id, 'farm_id' => $this->secondFarm->id,
        'commodity_id' => DB::table('commodities')->where('code', 'banana')->soleValue('id'),
        'iso_year' => 2026, 'iso_week' => 53, 'product_specification_id' => $this->product->id,
        'grade' => $this->product->grade, 'produced_boxes' => 30,
    ]);
    $this->post($confirm)->assertSessionHasErrors('entries');
    $this->assertDatabaseCount('weekly_production_records', 1);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->secondFarm->id, 'produced_boxes' => 30]);

    $this->travelTo(new DateTimeImmutable('2027-01-11 00:00 Asia/Manila'));
    $this->post($confirm)->assertSessionHasErrors('week');
    $this->assertDatabaseCount('weekly_production_records', 1);
});

test('a workbook signed for another organization is rejected', function () {
    $file = ($this->downloadWorkbook)();
    $other = Organization::factory()->create(['enabled_workflows' => ['production']]);
    $otherActor = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($other, $otherActor);
    OperationalSite::factory()->for($other)->create();
    ProductSpecification::factory()->for($other)->create();
    $this->actingAs($otherActor)->put(route('organizations.activate', $other))->assertRedirect();
    $this->post(route('production.workbook.preview', $this->organization), ['week' => $this->week, 'workbook' => $file])->assertNotFound();
    $this->post(route('production.workbook.preview', $other), ['week' => $this->week, 'workbook' => $file])->assertSessionHasErrors('workbook');
    $this->assertDatabaseCount('weekly_production_records', 0);
});

test('estimates replace submitted cells and lock at confirmation of matching actuals', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->week = '2027-W01';
    $kind = ['kind' => 'estimate'];
    $prepare = function (array $cells, array $query = []): UploadedFile {
        $file = ($this->downloadWorkbook)($query);
        ($this->editWorkbook)($file, $cells);

        return $file;
    };
    $preview = route('production.workbook.preview', $this->organization);
    $submit = function (UploadedFile $file, array $params) use ($preview): string {
        $response = $this->post($preview, ['week' => $this->week, 'workbook' => $file] + $params)->assertSessionHasNoErrors()->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return route('production.workbook.confirm', [$this->organization, $query['preview']] + $params);
    };
    $estimate = $prepare(['B2' => 70, 'B3' => 0], $kind);
    $this->post($preview, ['week' => $this->week, 'workbook' => $estimate])->assertSessionHasErrors('workbook');
    $this->post($submit($estimate, $kind))->assertRedirect();
    $this->post($submit($prepare(['B2' => 110], $kind), $kind))->assertRedirect();
    $this->assertDatabaseCount('weekly_production_records', 2);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->firstFarm->id, 'estimated_boxes' => 110, 'produced_boxes' => null]);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->secondFarm->id, 'estimated_boxes' => 0]);
    $this->assertDatabaseHas('workbook_import_runs', ['workflow' => 'estimate', 'status' => 'confirmed']);

    $stale = $submit($prepare(['B2' => 120], $kind), $kind);
    $this->post($submit($prepare(['B2' => 115]), []))->assertSessionHasNoErrors()->assertRedirect();
    $this->post($stale)->assertRedirect()->assertSessionHasErrors('entries');
    $this->post($preview, ['week' => $this->week, 'workbook' => $prepare(['B2' => 120], $kind)] + $kind)->assertSessionHasErrors('entries');

    $this->get(route('production.report.show', [$this->organization, 'year' => 2027, 'week' => 1, 'farm_id' => $this->firstFarm->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('estimatedTotal', '110')->where('totalBoxes', '115')
            ->where('incomplete', 0)->where('report.rows.0.estimate', '110'));
    $this->get(route('production.report.show', [$this->organization, 'year' => 2027, 'week' => 1]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('estimatedTotal', '110')->where('totalBoxes', '115')->where('incomplete', 1));
});

test('estimates accept future weeks for staff and any valid week for system administrators', function () {
    $download = route('production.workbook.download', [$this->organization, 'kind' => 'estimate']);
    $this->get($download.'&week=2026-W53')->assertSessionHasErrors('week');
    $this->get($download.'&week=2027-W02')->assertDownload('production-estimate-template-2027-W02_2027-01-08_04-00-00.xlsx');
    $this->get($download.'&week=2027-W53')->assertSessionHasErrors('week');
    $admin = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $admin->id]);
    $this->actingAs($admin)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->get($download.'&week=2025-W01')->assertDownload();

    $this->organization->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    $this->get($download.'&week=2027-W02')->assertNotFound();
    $this->get($download.'&week=2027-W02&sample=1')->assertDownload('production-estimate-sample-2027-W02_2027-01-08_04-00-00.xlsx');
});
