<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Actions\InspectionCatalog;
use App\Models\Customer;
use App\Models\OperationalSite;
use App\Models\OperationalSiteType;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Production\Actions\WeeklyProductionWorkbook;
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
    $this->product = ProductSpecification::factory()->for($this->organization)->create(['grade' => 'A']);
    $this->facility = OperationalSite::factory()->for($this->organization)->create(['operational_site_type_id' => OperationalSiteType::whereName('Packing Facility')->sole()->id, 'code' => 'P01']);
    foreach ([$this->firstFarm, $this->secondFarm] as $i => $farm) {
        $farm->update(['box_farm_code' => '00'.($i + 1)]);
        DB::table('farm_facility_assignments')->insert(['organization_id' => $this->organization->id, 'grower_id' => $farm->grower_id, 'farm_id' => $farm->id, 'facility_id' => $this->facility->id]);
    }
    $market = DB::table('markets')->insertGetId(['organization_id' => $this->organization->id, 'name' => 'North']);
    foreach (['Cedar', 'Elm'] as $name) {
        $customer = Customer::factory()->for($this->organization)->create(['name' => $name]);
        DB::table('customer_product_specifications')->insert(['organization_id' => $this->organization->id, 'product_specification_id' => $this->product->id, 'customer_id' => $customer->id, 'market_id' => $market]);
    }
    $this->labels = array_keys(InspectionCatalog::options($this->organization));
    $this->line = fn (int $row, string $farm, int $quantity, string $receipt = '26-00001', string $date = '2026-12-28', int $label = 0): array => ["A$row" => $date, "B$row" => $receipt, "C$row" => $farm, "E$row" => $this->labels[$label], "F$row" => $quantity];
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
    expect($book->getSheetCount())->toBe(3)
        ->and($book->getSheet(2)->getCell('B2')->getValue())->toContain($this->firstFarm->name)
        ->and($book->getSheet(1)->getCell('A2')->getValue())->toContain($this->product->brand)
        ->and($sheet->getProtection()->getSheet())->toBeTrue()
        ->and($sheet->getStyle('B2')->getProtection()->getLocked())->toBe(Protection::PROTECTION_UNPROTECTED);
    $book->disconnectWorksheets();
    ($this->editWorkbook)($file, ($this->line)(2, '001', 42) + ($this->line)(3, '002', 0));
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
    ($this->editWorkbook)($revision, ($this->line)(2, '002', 10, '27-00002', '2027-01-01'));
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
        ->and($sheet->getCell('F2')->getValue())->toBeInt();
    $book->disconnectWorksheets();
    $preview = route('production.upload.preview', [$this->organization, 'actual']);
    $this->post($preview, ['week' => '2026-W52', 'workbook' => $file])->assertSessionHasErrors('week');
    $this->post($preview, ['week' => '2027-W01', 'workbook' => $file])->assertSessionHasErrors('workbook');
    ($this->editWorkbook)($file, ['F2' => '=1+2', 'F3' => -1]);
    $this->post($preview, ['week' => $this->week, 'workbook' => $file])->assertSessionHasErrors('workbook');
    $this->assertDatabaseCount('weekly_production_records', 0);

    $administrator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $administrator->id]);
    $this->actingAs($administrator)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->get(route('production.upload.download', ['organizationId' => $this->organization->id, 'kind' => 'actual', 'week' => '2026-W52']))->assertNotFound();
    $this->get(route('production.upload.download', ['organizationId' => $this->organization->id, 'kind' => 'actual', 'week' => '2026-W52', 'sample' => 1]))->assertSessionHasErrors('week');
    $this->get(route('production.upload.download', ['organizationId' => $this->organization->id, 'kind' => 'actual', 'week' => '2027-W02', 'sample' => 1]))->assertSessionHasErrors('week');
});

test('actual uploads enforce the same window for administrators', function () {
    $this->travelTo(new DateTimeImmutable('2028-01-02 16:00:00 UTC'));
    $show = route('production.upload.show', [$this->organization, 'actual']);
    $download = route('production.upload.download', [$this->organization, 'actual']);
    $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('weeks', ['2028-W01', '2027-W52']));
    $this->get($download.'?week=2027-W01')->assertSessionHasErrors('week');

    $administrator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $administrator->id]);
    $this->actingAs($administrator)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('weeks', ['2028-W01', '2027-W52']));
    $this->get($download.'?week=2027-W01')->assertSessionHasErrors('week');
    $this->get($download.'?week=2025-W52')->assertSessionHasErrors('week');
    $this->get($download.'?week=2028-W02')->assertSessionHasErrors('week');
});

test('demo actual samples prioritize missing farms and allow new receipts while current week estimate samples remain available', function () {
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
    expect($book->getActiveSheet()->getCell('C2')->getValue())->toBe('002');
    $book->disconnectWorksheets();
    DB::table('weekly_production_records')->insert($record + ['farm_id' => $this->secondFarm->id]);
    $this->get(route('production.upload.download', [$this->organization, 'actual', 'week' => $this->week, 'sample' => 1]))->assertDownload();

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
    $altered = ($this->downloadWorkbook)(['sample' => 1]);
    ($this->editWorkbook)($altered, ['B2' => 501]);
    $this->post(route('production.upload.preview', [$this->organization, 'actual']), ['week' => $this->week, 'workbook' => $altered])
        ->assertSessionHasErrors(['workbook' => $message]);
    $this->assertDatabaseCount('weekly_production_records', 0);
    $this->assertDatabaseCount('workbook_import_runs', 2);
    $this->post(route('production.upload.preview', [$this->organization, 'actual']), ['week' => $this->week, 'workbook' => $file])->assertSessionHasNoErrors();
});

test('confirmation rolls back all farms when a later farm changed and expires when the upload window closes', function () {
    $file = ($this->downloadWorkbook)();
    ($this->editWorkbook)($file, ($this->line)(2, '001', 12) + ($this->line)(3, '002', 22));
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
    DB::table('production_batches')->insert(['organization_id' => $this->organization->id, 'farm_id' => $this->secondFarm->id, 'facility_id' => $this->facility->id, 'production_date' => '2026-12-28', 'batch_delivery_receipt_number' => '26-00001', 'created_by' => $this->actor->id]);
    $this->post($confirm)->assertSessionHasErrors('workbook.0');
    $this->assertDatabaseCount('production_batches', 1);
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
    $this->post($submit($prepare(($this->line)(2, '001', 115, '27-00001', '2027-01-04')), 'actual'))->assertSessionHasNoErrors()->assertRedirect();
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
        ->assertSessionHasErrors('week');
    $this->assertDatabaseHas('weekly_production_records', ['farm_id' => $this->firstFarm->id, 'estimated_boxes' => 100, 'produced_boxes' => 0]);
});

test('staff can import estimates for the current and next week including system administrators', function () {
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
    $this->get($download.'?week=2025-W01')->assertSessionHasErrors('week');
    $this->get($download.'?week=2027-W03')->assertSessionHasErrors('week');
    $this->get($show.'?week=2025-W01')->assertInertia(fn (AssertableInertia $page) => $page->where('selectedWeek', null));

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

test('multiple crews and customers add to one weekly total and edits apply to one receipt line', function () {
    $this->week = '2027-W01';
    $file = ($this->downloadWorkbook)();
    ($this->editWorkbook)($file, ($this->line)(2, '001', 100, '27-00001', '2027-01-04') + ($this->line)(3, '001', 50, '27-00001', '2027-01-04', 1) + ($this->line)(4, '001', 80, '27-00002', '2027-01-04') + ($this->line)(5, '001', 20, '27-00003', '2027-01-05'));
    $url = route('production.upload.preview', [$this->organization, 'actual']);
    $payload = ['week' => $this->week, 'workbook' => $file];
    $response = $this->post($url, $payload)->assertSessionHasNoErrors();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    $this->post(route('production.upload.confirm', [$this->organization, 'actual', $query['preview']]))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('production_batches', 3);
    $this->assertDatabaseCount('production_batch_items', 4);
    $this->assertDatabaseHas('weekly_production_records', ['produced_boxes' => 250]);
    $this->post($url, $payload)->assertSessionHasErrors('workbook.0');
    $filter = ['farm_id' => $this->firstFarm->id, 'year' => 2027, 'week' => 1];
    $this->get(route('production.report.show', [$this->organization] + $filter))->assertInertia(fn (AssertableInertia $page) => $page->has('report.batches', 4));
    $patch = route('production.report.quantity.update', $this->organization);
    $fields = $filter + ['product_id' => $this->product->id, 'grade' => 'A', 'actual' => '110', 'before_actual' => '100', 'before_estimate' => null];
    $this->patch($patch, $fields)->assertSessionHasErrors('actual');
    $fields['batch_item_id'] = DB::table('production_batch_items')->where('quantity', 100)->soleValue('id');
    $this->patch($patch, ['farm_id' => $this->secondFarm->id] + $fields)->assertNotFound();
    $this->patch($patch, ['actual' => 201] + $fields)->assertSessionHasErrors('actual');
    $this->patch($patch, $fields)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('production_batch_edits', ['item_id' => $fields['batch_item_id'], 'previous_boxes' => 100, 'new_boxes' => 110]);
    $this->assertDatabaseHas('weekly_production_records', ['produced_boxes' => 260]);
    $this->assertDatabaseHas('production_batch_items', ['id' => $fields['batch_item_id'], 'quantity' => 110]);
    $this->get(route('production.report.show', [$this->organization] + $filter))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('report.batches', function ($batches) use ($fields) {
            $line = collect($batches)->firstWhere('id', $fields['batch_item_id']);

            return $line['uploader'] === $this->actor->name && $line['history'][0]['editor'] === $this->actor->name && $line['history'][0]['new_boxes'] === 110;
        }));
    $this->patch($patch, $fields)->assertSessionHasErrors('entries');
});

test('a malformed receipt line blocks every row and identifies the problem', function () {
    $file = ($this->downloadWorkbook)();
    $line = $this->line;
    ($this->editWorkbook)($file, $line(2, '001', 12) + $line(3, '001', 25) + $line(4, '001', 20, '26-00001', '2026-12-29', 1) + $line(5, '001', 1, '27-00002') + ['D6' => 'UNASSIGNED'] + $line(6, '002', 20) + ['E7' => 'Foreign option'] + $line(7, '002', 12) + $line(8, '002', -1));
    $this->post(route('production.upload.preview', [$this->organization, 'actual']), ['week' => $this->week, 'workbook' => $file])
        ->assertSessionHasErrors(['workbook.0', 'workbook.1', 'workbook.2', 'workbook.3', 'workbook.4', 'workbook.5']);
    expect(session('errors')->first('workbook.0'))->toContain('Row 3', 'Consolidate');
    $this->assertDatabaseCount('production_batches', 0);
});

test('two encoders can confirm distinct receipts in reverse order without losing production or estimates', function () {
    $this->week = '2027-W01';
    $review = function (string $kind, array $cells): string {
        $file = ($this->downloadWorkbook)(['kind' => $kind]);
        ($this->editWorkbook)($file, $cells);
        $response = $this->post(route('production.upload.preview', [$this->organization, $kind]), [
            'week' => $this->week, 'workbook' => $file,
        ])->assertSessionHasNoErrors();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return route('production.upload.confirm', [$this->organization, $kind, $query['preview']]);
    };
    $this->post($review('estimate', ['B2' => 200]))->assertSessionHasNoErrors();
    $encoders = User::factory()->count(2)->create();
    setPermissionsTeamId($this->organization->id);
    foreach ($encoders as $encoder) {
        $encoder->organizations()->attach($this->organization);
        $encoder->assignRole('Encoder');
    }
    setPermissionsTeamId(null);
    $this->actingAs($encoders[0])->put(route('organizations.activate', $this->organization))->assertRedirect();
    $first = $review('actual', ($this->line)(2, '001', 100, '27-01001', '2027-01-04'));
    $this->actingAs($encoders[1])->put(route('organizations.activate', $this->organization))->assertRedirect();
    $second = $review('actual', ($this->line)(2, '001', 60, '27-01002', '2027-01-04'));
    $this->post($first)->assertNotFound();
    $this->post($second)->assertSessionHasNoErrors();
    $this->actingAs($encoders[0])->post($first)->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseCount('production_batches', 2);
    $this->assertDatabaseHas('weekly_production_records', ['estimated_boxes' => 200, 'produced_boxes' => 160]);
    $this->actingAs($this->actor)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('productionSummary.producedBoxes', 160)->where('productionSummary.attainment', '80.0%'));
});

test('a farm with two facilities requires a selection and rechecks the assignment on confirmation', function () {
    $facility = OperationalSite::factory()->for($this->organization)->create([
        'operational_site_type_id' => $this->facility->operational_site_type_id, 'code' => 'P02',
    ]);
    DB::table('farm_facility_assignments')->insert([
        'organization_id' => $this->organization->id, 'farm_id' => $this->firstFarm->id,
        'facility_id' => $facility->id, 'grower_id' => $this->firstFarm->grower_id,
    ]);
    $file = ($this->downloadWorkbook)();
    ($this->editWorkbook)($file, ($this->line)(2, '001', 30) + ($this->line)(3, '002', 90));
    $preview = route('production.upload.preview', [$this->organization, 'actual']);
    $payload = ['week' => $this->week, 'workbook' => $file];
    $this->post($preview, $payload)->assertSessionHasErrors(['workbook.0' => 'Row 2: Choose a packing facility assigned to this farm.']);
    ($this->editWorkbook)($file, ['D2' => 'P02']);
    $response = $this->post($preview, $payload)->assertSessionHasNoErrors();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    DB::table('farm_facility_assignments')->where('facility_id', $facility->id)->delete();
    $this->post(route('production.upload.confirm', [$this->organization, 'actual', $query['preview']]))->assertSessionHasErrors('workbook.0');
    $this->assertDatabaseCount('production_batches', 0);
    $this->assertDatabaseCount('weekly_production_records', 0);
});

test('a sample estimate retains the full catalog but proposes three targets for at most ten farms', function () {
    $this->week = '2027-W01';
    $this->organization->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    OperationalSite::factory()->count(10)->for($this->organization)->create();
    ProductSpecification::factory()->count(4)->for($this->organization)->create(['grade' => 'A']);
    $file = ($this->downloadWorkbook)(['kind' => 'estimate', 'sample' => 1]);
    $values = app(WeeklyProductionWorkbook::class)->read($this->organization, $this->week, $file->getPathname());

    expect($values)->toHaveCount(10);
    foreach ($values as $targets) {
        expect($targets)->toHaveCount(3);
    }
});
