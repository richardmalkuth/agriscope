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
        $kind = $query['kind'] ?? 'actual';
        unset($query['kind']);
        $response = $this->get(route('production.upload.download', ['organizationId' => $this->organization->id, 'kind' => $kind, 'week' => $this->week] + $query))->assertDownload();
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
    $preview = route('production.upload.preview', [$this->organization, 'actual']);
    $response = $this->post($preview, ['week' => $this->week, 'workbook' => $file])->assertSessionHasNoErrors()->assertRedirect();
    $review = $response->headers->get('Location');
    parse_str(parse_url($review, PHP_URL_QUERY), $query);
    $this->get($review)->assertInertia(fn (AssertableInertia $page) => $page
        ->has('draft.groups', 2)->where('draft.groups.1.changes.0.after', '0'));
    $this->assertDatabaseCount('weekly_production_records', 0);
    $this->assertDatabaseHas('workbook_import_runs', ['workflow' => 'production', 'status' => 'ready', 'entries' => 2]);
    $confirm = route('production.upload.confirm', [$this->organization, 'actual', $query['preview']]);
    $this->post($confirm)->assertRedirect();
    $this->assertDatabaseHas('workbook_import_runs', ['workflow' => 'production', 'status' => 'confirmed', 'entries' => 2]);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->firstFarm->id, 'produced_boxes' => 42]);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->secondFarm->id, 'produced_boxes' => 0]);
    $this->post($confirm)->assertNotFound();

    $revision = ($this->downloadWorkbook)();
    ($this->editWorkbook)($revision, ['B3' => 10]);
    $response = $this->post($preview, ['week' => $this->week, 'workbook' => $revision])->assertSessionHasNoErrors()->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    $this->post(route('production.upload.confirm', [$this->organization, 'actual', $query['preview']]))->assertRedirect();
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->firstFarm->id, 'produced_boxes' => 42]);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->secondFarm->id, 'produced_boxes' => 10]);
});

test('demo samples are prefilled and locked and uploads check workbook cells and allowed weeks', function () {
    expect(route('production.upload.show', [$this->organization, 'actual']))->toEndWith('/production/actual/upload')
        ->and(route('production.upload.show', [$this->organization, 'estimate']))->toEndWith('/production/estimate/upload');
    $this->get(route('production.upload.download', ['organizationId' => $this->organization->id, 'kind' => 'actual', 'week' => $this->week, 'sample' => 1]))->assertNotFound();
    $this->organization->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    $this->get(route('production.upload.show', [$this->organization, 'actual']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canDownloadSample', true));
    $this->get(route('production.upload.download', ['organizationId' => $this->organization->id, 'kind' => 'actual', 'week' => $this->week]))->assertNotFound();
    $file = ($this->downloadWorkbook)(['sample' => 1]);
    $book = (new Reader)->load($file->getPathname());
    $sheet = $book->getSheet(0);
    expect($sheet->getProtection()->getSheet())->toBeTrue()
        ->and($sheet->getStyle('B2')->getProtection()->getLocked())->not->toBe(Protection::PROTECTION_UNPROTECTED)
        ->and($sheet->getCell('B2')->getValue())->toBeInt();
    $book->disconnectWorksheets();
    $preview = route('production.upload.preview', [$this->organization, 'actual']);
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
    $this->get(route('production.upload.download', ['organizationId' => $this->organization->id, 'kind' => 'actual', 'week' => '2026-W52']))->assertNotFound();
    $this->get(route('production.upload.download', ['organizationId' => $this->organization->id, 'kind' => 'actual', 'week' => '2026-W52', 'sample' => 1]))->assertDownload();
    $this->get(route('production.upload.download', ['organizationId' => $this->organization->id, 'kind' => 'actual', 'week' => '2027-W02', 'sample' => 1]))->assertSessionHasErrors('week');
});

test('actual uploads retain all prior reporting years from 2026 for system administrators only', function () {
    $this->travelTo(new DateTimeImmutable('2028-01-02 16:00:00 UTC'));
    $show = route('production.upload.show', [$this->organization, 'actual']);
    $download = route('production.upload.download', [$this->organization, 'actual']);
    $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('weeks', ['2028-W01', '2027-W52']));
    $this->get($download.'?week=2027-W01')->assertSessionHasErrors('week');

    $administrator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $administrator->id]);
    $this->actingAs($administrator)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page
        ->has('weeks', 106)->where('weeks.0', '2028-W01')->where('weeks.1', '2027-W52')
        ->where('weeks.52', '2027-W01')->where('weeks.53', '2026-W53')->where('weeks.105', '2026-W01'));
    $this->get($download.'?week=2027-W01')->assertDownload();
    $this->get($download.'?week=2025-W52')->assertSessionHasErrors('week');
    $this->get($download.'?week=2028-W02')->assertSessionHasErrors('week');
});

test('demo actual samples skip confirmed cells while current week estimate samples remain available', function () {
    $this->week = '2027-W01';
    $this->organization->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    $commodityId = DB::table('commodities')->where('code', 'banana')->soleValue('id');
    $record = [
        'organization_id' => $this->organization->id,
        'commodity_id' => $commodityId,
        'iso_year' => 2027,
        'iso_week' => 1,
        'product_specification_id' => $this->product->id,
        'grade' => $this->product->grade,
        'produced_boxes' => 20,
    ];
    DB::table('weekly_production_records')->insert($record + ['farm_id' => $this->firstFarm->id]);

    $file = ($this->downloadWorkbook)(['sample' => 1]);
    $book = (new Reader)->load($file->getPathname());
    expect($book->getActiveSheet()->getCell('B2')->getValue())->toBeNull()
        ->and($book->getActiveSheet()->getCell('B3')->getValue())->toBeInt();
    $book->disconnectWorksheets();

    DB::table('weekly_production_records')->insert($record + ['farm_id' => $this->secondFarm->id]);
    $message = 'Every farm and product already has confirmed actual production for 2027-W01. Choose another week to download a sample workbook.';
    $this->get(route('production.upload.download', [$this->organization, 'actual', 'week' => $this->week, 'sample' => 1]))
        ->assertRedirect(route('production.upload.show', [$this->organization, 'actual', 'week' => $this->week]));
    $this->get(route('production.upload.show', [$this->organization, 'actual', 'week' => $this->week]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('downloadError', $message)->where('selectedWeek', $this->week));

    $file = ($this->downloadWorkbook)(['kind' => 'estimate', 'sample' => 1]);
    $book = (new Reader)->load($file->getPathname());
    expect($book->getActiveSheet()->getCell('B2')->getValue())->toBeInt()
        ->and($book->getActiveSheet()->getCell('B3')->getValue())->toBeInt();
    $book->disconnectWorksheets();
});

test('public demo accounts share one daily upload across workflows and can confirm their preview', function () {
    $this->week = '2027-W01';
    $this->organization->forceFill(['demo_key' => Organization::PUBLIC_DEMO, 'enabled_workflows' => ['production', 'inspection']])->save();
    $this->actor->forceFill(['demo_role' => 'Encoder'])->save();
    setPermissionsTeamId($this->organization->id);
    $this->actor->syncRoles(['Encoder']);
    $actual = ($this->downloadWorkbook)(['sample' => 1]);
    $estimate = ($this->downloadWorkbook)(['kind' => 'estimate', 'sample' => 1]);
    $review = $this->post(route('production.upload.preview', [$this->organization, 'actual']), ['week' => $this->week, 'workbook' => $actual])
        ->assertSessionHasNoErrors()->assertRedirect();
    parse_str(parse_url($review->headers->get('Location'), PHP_URL_QUERY), $query);
    $this->post(route('production.upload.confirm', [$this->organization, 'actual', $query['preview']]))->assertSessionHasNoErrors();
    $this->post(route('production.upload.preview', [$this->organization, 'estimate']), ['week' => $this->week, 'workbook' => $estimate])->assertSessionHasErrors('workbook');
    $this->postJson(route('inspection-upload.preview', $this->organization), ['workbook' => UploadedFile::fake()->create('inspection.xlsx')])
        ->assertUnprocessable()->assertJsonValidationErrors('workbook');
    $this->assertDatabaseCount('workbook_import_runs', 1);

    $this->travel(24)->hours();
    $this->post(route('production.upload.preview', [$this->organization, 'estimate']), ['week' => $this->week, 'workbook' => $estimate])->assertSessionHasNoErrors();
});

test('public production uploads reject modified and wrong-workflow samples before parsing', function () {
    $this->week = '2027-W01';
    $this->organization->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    $this->actor->forceFill(['demo_role' => 'Encoder'])->save();
    setPermissionsTeamId($this->organization->id);
    $this->actor->syncRoles(['Encoder']);
    $file = ($this->downloadWorkbook)(['sample' => 1]);
    $message = 'Upload an unchanged sample workbook downloaded from this account for this workflow within the past seven days.';
    $this->post(route('production.upload.preview', [$this->organization, 'estimate']), ['week' => $this->week, 'workbook' => $file])
        ->assertSessionHasErrors(['workbook' => $message]);
    $this->travel(24)->hours();
    $altered = ($this->downloadWorkbook)(['sample' => 1]);
    ($this->editWorkbook)($altered, ['B2' => 501]);
    $this->post(route('production.upload.preview', [$this->organization, 'actual']), ['week' => $this->week, 'workbook' => $altered])
        ->assertSessionHasErrors(['workbook' => $message]);
    $this->assertDatabaseCount('weekly_production_records', 0);
    $this->assertDatabaseCount('workbook_import_runs', 2);
});

test('confirmation rolls back all farms when a later farm changed and expires when the upload window closes', function () {
    $file = ($this->downloadWorkbook)();
    ($this->editWorkbook)($file, ['B2' => 12, 'B3' => 22]);
    $response = $this->post(route('production.upload.preview', [$this->organization, 'actual']), ['week' => $this->week, 'workbook' => $file])
        ->assertSessionHasNoErrors()->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    $confirm = route('production.upload.confirm', [$this->organization, 'actual', $query['preview']]);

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
    $this->post(route('production.upload.preview', [$this->organization, 'actual']), ['week' => $this->week, 'workbook' => $file])->assertNotFound();
    $this->post(route('production.upload.preview', [$other, 'actual']), ['week' => $this->week, 'workbook' => $file])->assertSessionHasErrors('workbook');
    $this->assertDatabaseCount('weekly_production_records', 0);
});

test('current week estimates can change after matching actuals are confirmed', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->week = '2027-W01';
    $kind = ['kind' => 'estimate'];
    $prepare = function (array $cells, array $query = []): UploadedFile {
        $file = ($this->downloadWorkbook)($query);
        ($this->editWorkbook)($file, $cells);

        return $file;
    };
    $submit = function (UploadedFile $file, string $quantity = 'estimate'): string {
        $response = $this->post(route('production.upload.preview', [$this->organization, $quantity]), ['week' => $this->week, 'workbook' => $file])->assertSessionHasNoErrors()->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return route('production.upload.confirm', [$this->organization, $quantity, $query['preview']]);
    };
    $estimate = $prepare(['B2' => 70, 'B3' => 0], $kind);
    $this->post(route('production.upload.preview', [$this->organization, 'actual']), ['week' => $this->week, 'workbook' => $estimate])->assertSessionHasErrors('workbook');
    $this->post($submit($estimate))->assertRedirect();
    $this->post($submit($prepare(['B2' => 110], $kind)))->assertRedirect();
    $this->assertDatabaseCount('weekly_production_records', 2);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->firstFarm->id, 'estimated_boxes' => 110, 'produced_boxes' => null]);
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->secondFarm->id, 'estimated_boxes' => 0]);
    $this->assertDatabaseHas('workbook_import_runs', ['workflow' => 'estimate', 'status' => 'confirmed']);

    $pendingEstimate = $submit($prepare(['B2' => 120], $kind));
    $this->post($submit($prepare(['B2' => 115]), 'actual'))->assertSessionHasNoErrors()->assertRedirect();
    $this->post($pendingEstimate)->assertSessionHasNoErrors()->assertRedirect();
    $this->post($submit($prepare(['B2' => 130], $kind)))->assertSessionHasNoErrors()->assertRedirect();

    $this->get(route('production.report.show', [$this->organization, 'year' => 2027, 'week' => 1, 'farm_id' => $this->firstFarm->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('estimatedTotal', '130')->where('totalBoxes', '115')
            ->where('incomplete', 0)->where('report.rows.0.estimate', '130'));
    $this->get(route('production.report.show', [$this->organization, 'year' => 2027, 'week' => 1]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('estimatedTotal', '130')->where('totalBoxes', '115')->where('incomplete', 1));
});

test('a current week estimate draft cannot replace an estimate with confirmed actuals after the Manila week ends', function () {
    $this->week = '2027-W01';
    $admin = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $admin->id]);
    $this->actingAs($admin)->put(route('organizations.activate', $this->organization))->assertRedirect();
    DB::table('weekly_production_records')->insert([
        'organization_id' => $this->organization->id, 'farm_id' => $this->firstFarm->id,
        'commodity_id' => DB::table('commodities')->where('code', 'banana')->soleValue('id'),
        'iso_year' => 2027, 'iso_week' => 1, 'product_specification_id' => $this->product->id,
        'grade' => $this->product->grade, 'estimated_boxes' => 100, 'produced_boxes' => 0,
    ]);
    $file = ($this->downloadWorkbook)(['kind' => 'estimate']);
    ($this->editWorkbook)($file, ['B2' => 120]);
    $preview = $this->post(route('production.upload.preview', [$this->organization, 'estimate']), ['week' => $this->week, 'workbook' => $file])
        ->assertSessionHasNoErrors()->assertRedirect();
    parse_str(parse_url($preview->headers->get('Location'), PHP_URL_QUERY), $query);

    $this->travelTo(new DateTimeImmutable('2027-01-11 00:00 Asia/Manila'));
    $this->post(route('production.upload.confirm', [$this->organization, 'estimate', $query['preview']]))
        ->assertSessionHasErrors('entries');
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->firstFarm->id, 'estimated_boxes' => 100, 'produced_boxes' => 0]);
});

test('staff can import estimates for the current and next week while system administrators may use any valid week', function () {
    $show = route('production.upload.show', [$this->organization, 'estimate']);
    $download = route('production.upload.download', [$this->organization, 'estimate']);
    $preview = route('production.upload.preview', [$this->organization, 'estimate']);
    $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('weeks', ['2027-W01', '2027-W02']));
    $this->get($show.'?week=2027-W03')->assertInertia(fn (AssertableInertia $page) => $page->where('selectedWeek', null));
    $this->get($download.'?week=2027-W03')->assertSessionHasErrors('week');
    $this->post($preview, ['week' => '2027-W03', 'workbook' => UploadedFile::fake()->create('production.xlsx')])->assertSessionHasErrors('week');
    $this->get($download.'?week=2026-W53')->assertSessionHasErrors('week');
    $this->get($download.'?week=2027-W02')->assertDownload('production-estimate-template-2027-W02_2027-01-08_04-00-00.xlsx');
    $this->get($download.'?week=2027-W53')->assertSessionHasErrors('week');
    $admin = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $admin->id]);
    $this->actingAs($admin)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->get($download.'?week=2025-W01')->assertDownload();
    $this->get($download.'?week=2027-W03')->assertDownload();
    $this->get($show.'?week=2025-W01')->assertInertia(fn (AssertableInertia $page) => $page->where('selectedWeek', '2025-W01'));

    $this->organization->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    $this->get($download.'?week=2027-W02')->assertNotFound();
    $this->get($download.'?week=2027-W02&sample=1')->assertDownload('production-estimate-sample-2027-W02_2027-01-08_04-00-00.xlsx');
});

test('estimate upload windows follow the Manila week across the year boundary and at confirmation', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-31 12:00 Asia/Manila'));
    $this->get(route('production.upload.show', [$this->organization, 'estimate']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('weeks', ['2026-W53', '2027-W01']));
    $file = ($this->downloadWorkbook)(['kind' => 'estimate']);
    ($this->editWorkbook)($file, ['B2' => 75]);
    $response = $this->post(route('production.upload.preview', [$this->organization, 'estimate']), ['week' => $this->week, 'workbook' => $file])
        ->assertSessionHasNoErrors()->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    $this->travelTo(new DateTimeImmutable('2027-01-04 00:00 Asia/Manila'));
    $this->post(route('production.upload.confirm', [$this->organization, 'estimate', $query['preview']]))->assertSessionHasErrors('week');
    $this->assertDatabaseCount('weekly_production_records', 0);
});
