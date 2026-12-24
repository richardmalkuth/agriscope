<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Actions\InspectionCatalog;
use App\Models\OperationalSite;
use App\Models\OperationalSiteType;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function inspectionWorkbook(array $samples, bool $extraSheet = false): UploadedFile
{
    $file = UploadedFile::fake()->create('inspection.xlsx');
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    if ($extraSheet) {
        $book->createSheet();
    }
    $headers = ['Date', 'Boxcode', 'Phcode', 'Grower Name', 'Packer Code', 'Time Code', 'Day Code', 'Total no. of Fingers', 'No. of Fingers with Defects', 'Score', 'Box Weight', 'Hand Code', 'Brand', 'Consignee', 'Market'];
    $rows = [2 => ['A' => 'Product selection'] + array_combine(range('B', 'P'), $headers), 3 => [], 4 => []];
    for ($hand = 0; $hand < 12; $hand++) {
        $start = 17 + 15 * $hand;
        $rows[2][Coordinate::stringFromColumnIndex($start)] = 'HAND '.($hand + 1);
        foreach (['Weight', 'Calibration', 'Finger Length', 'No. of Fingers', 'Total defects'] as $i => $label) {
            $rows[3][Coordinate::stringFromColumnIndex($start + $i)] = $label;
        }
        for ($slot = 0; $slot < 5; $slot++) {
            $code = Coordinate::stringFromColumnIndex($start + 5 + $slot * 2);
            $rows[3][$code] = '#'.($slot + 1);
            $rows[4][$code] = 'Defect Code';
            $rows[4][Coordinate::stringFromColumnIndex($start + 6 + $slot * 2)] = '# of Defects';
        }
    }
    $rows[2]['GO'] = 'REMARKS';
    foreach ($rows + $samples as $number => $values) {
        foreach ($values as $col => $value) {
            if (is_int($value) || is_float($value) || str_starts_with($value, '=')) {
                $sheet->setCellValue($col.$number, $value);
            } else {
                $sheet->setCellValueExplicit($col.$number, $value, DataType::TYPE_STRING);
            }
        }
    }
    (new Xlsx($book))->setPreCalculateFormulas(false)->save($file->getPathname());
    $book->disconnectWorksheets();

    return $file;
}

function inspectionFarm(Organization $org, string $code): OperationalSite
{
    $farm = OperationalSite::factory()->for($org)->create(['code' => $code]);
    $facility = OperationalSite::factory()->for($org)->create(['grower_id' => $farm->grower_id, 'code' => 'P'.$code,
        'operational_site_type_id' => OperationalSiteType::whereName('Packing Facility')->sole()->id]);
    $farm->facilities()->attach($facility, ['organization_id' => $org->id, 'grower_id' => $farm->grower_id, 'packing_house_code' => '811', 'production_ph_code' => '922']);

    return $farm;
}

beforeEach(function () {
    $this->workbookMemoryLimit = ini_set('memory_limit', '256M');
});

afterEach(function () {
    gc_collect_cycles();
    ini_set('memory_limit', $this->workbookMemoryLimit);
});

beforeEach(function () {
    $this->travelTo(new DateTimeImmutable('2027-01-03 12:00:00'));
    $this->org = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    $this->admin = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $this->admin);
    $this->farm = inspectionFarm($this->org, '007');
    $this->actingAs($this->admin)->put(route('organizations.activate', $this->org));
    $this->url = route('inspection-upload.preview', $this->org);
    $this->selection = ['year' => 2026, 'week' => 53];
    $item = ProductSpecification::factory()->for($this->org)->create(['grade' => 'A']);
    $customer = $this->org->customers()->create(['name' => 'Demo consignee']);
    $market = DB::table('markets')->insertGetId(['organization_id' => $this->org->id, 'name' => 'Demo market']);
    DB::table('customer_product_specifications')->insert(['organization_id' => $this->org->id, 'product_specification_id' => $item->id, 'customer_id' => $customer->id, 'market_id' => $market]);
    $this->sample = ['A' => array_key_first(InspectionCatalog::options($this->org)), 'B' => '2027-01-03', 'C' => '0400701037', 'L' => '12.5', 'T' => '15', 'V' => 'UW', 'W' => '15'];
});

test('a clean inspection workbook previews and a single unknown code rejects all samples', function () {
    $this->get(route('inspection-upload.show', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->component('inspection-upload')->missing('farms'));
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $this->sample])])
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('samples', 1)->assertJsonCount(0, 'errors');
    $foreign = Organization::factory()->create();
    inspectionFarm($foreign, '099');
    $rows = [5 => $this->sample, 9 => array_replace($this->sample, ['C' => '1109901037'])];
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook($rows)])
        ->assertOk()->assertJsonPath('ready', false)->assertJsonPath('samples', 2)->assertJsonPath('errors.0.row', 9)
        ->assertJsonPath('errors.0.field', 'Phcode')->assertJsonPath('errors.0.reason', fn ($reason) => str_contains($reason, '099'))
        ->assertJsonPath('canManageCatalog', true);
});

test('inspection preview reports field errors and rejects extra worksheets', function () {
    $row = array_replace($this->sample, ['B' => '2027-01-04', 'L' => '', 'V' => 'UNKNOWN', 'W' => '0']);
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([7 => $row])])
        ->assertOk()->assertJsonPath('ready', false)->assertJsonCount(4, 'errors');
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([], true)])
        ->assertUnprocessable()->assertJsonValidationErrors('workbook');
});

test('inspection preview enforces tenant farm workflow and dedicated internal permission', function () {
    $foreign = Organization::factory()->create();
    $this->postJson(route('inspection-upload.preview', $foreign))->assertNotFound();
    $member = User::factory()->create();
    $member->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $this->actingAs($member)->put(route('organizations.activate', $this->org));
    $this->postJson($this->url)->assertForbidden();
    setPermissionsTeamId($this->org->id);
    $member->assignRole('Encoder');
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => array_replace($this->sample, ['C' => '0409901037'])])])
        ->assertOk()->assertJsonPath('canManageCatalog', false);
    $member->organizations()->updateExistingPivot($this->org, ['portal_only' => true]);
    $this->postJson($this->url)->assertForbidden();
    $this->actingAs($this->admin);
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->postJson($this->url)->assertForbidden();
});

test('inspection preview flags duplicate samples across a multi-farm file and ignores calculated cells in otherwise empty rows', function () {
    inspectionFarm($this->org, '098');
    $rows = [5 => $this->sample, 6 => ['D' => '007', 'I' => '0', 'J' => '0', 'K' => '--', 'U' => '0'], 7 => $this->sample,
        8 => array_replace($this->sample, ['C' => '0409801037'])];
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook($rows)])
        ->assertOk()->assertJsonPath('ready', false)->assertJsonPath('samples', 3)->assertJsonPath('canManageCatalog', false)
        ->assertJsonCount(2, 'errors')->assertJsonPath('errors.0.row', 5)->assertJsonPath('errors.1.row', 7);
});

test('a workbook resolves two farms sharing one facility using their distinct farm site codes', function () {
    $otherFarm = OperationalSite::factory()->for($this->org)->create(['grower_id' => $this->farm->grower_id, 'code' => 'Orchard - 008', 'box_farm_code' => '008']);
    $otherFarm->facilities()->attach($this->farm->facilities()->sole(), [
        'organization_id' => $this->org->id, 'grower_id' => $this->farm->grower_id,
        'packing_house_code' => '811', 'production_ph_code' => '922',
    ]);
    $facility = $this->farm->facilities()->sole();
    $facility->update(['code' => '811']);
    $validRows = [5 => $this->sample, 6 => array_replace($this->sample, ['C' => '0400801037'])];
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook($validRows)])
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('samples', 2);
    $rows = [5 => $this->sample, 6 => array_replace($this->sample, ['C' => '0481101037']), 7 => array_replace($this->sample, ['C' => '0492201037'])];
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook($rows)])
        ->assertOk()->assertJsonPath('ready', false)->assertJsonCount(2, 'errors')
        ->assertJsonPath('errors.0.row', 6)->assertJsonPath('errors.1.row', 7);
});

test('native Excel dates and template formulas preview while a formula entered as sample data blocks the workbook', function () {
    $row = array_replace($this->sample, ['B' => 46390, 'D' => '=MID(C5,2,3)', 'G' => '=LEFT(C5,2)', 'H' => '=MID(C5,10,1)', 'I' => '=T5', 'J' => '=U5', 'K' => '=IFERROR((I5-J5)/I5,0)', 'U' => '=SUM(W5,Y5,AA5,AC5,AE5)']);
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $row, 9 => ['D' => '=MID(C9,2,3)']])])
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('samples', 1);
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => array_replace($row, ['L' => '=12+1'])])])
        ->assertOk()->assertJsonPath('ready', false)->assertJsonPath('errors.0.row', 5);
});

test('invalid time block packing date and weekday each identify the bad box row', function () {
    $rows = [5 => $this->sample, 6 => array_replace($this->sample, ['C' => '0300702318'])];
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook($rows)])
        ->assertOk()->assertJsonPath('ready', false)->assertJsonCount(3, 'errors')
        ->assertJsonPath('errors.0.row', 6)->assertJsonPath('errors.0.field', 'Timecode')
        ->assertJsonPath('errors.1.field', 'Boxcode')->assertJsonPath('errors.2.field', 'Daycode');
});

test('current-week packing dates determine the reporting week across New Year and leap day', function (string $uploadedAt, string $week, string $code, string $date) {
    $this->travelTo(new DateTimeImmutable($uploadedAt));
    $sample = array_replace($this->sample, ['B' => $date, 'C' => $code]);
    $this->postJson($this->url, ['workbook' => inspectionWorkbook([5 => $sample])])
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('reportingWeek', $week);
})->with([
    ['2026-01-01 12:00 UTC', '2026-W01', '0400712291', '2025-12-29'],
    ['2028-02-28 12:00 UTC', '2028-W09', '0400702292', '2028-02-29'],
]);

test('the twelfth hand accepts a weight and fifth defect pair and reports its own invalid fields', function () {
    $sample = $this->sample + ['FZ' => '1.25', 'GC' => '14', 'GD' => '=GN5', 'GM' => 'NS', 'GN' => '2'];
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $sample])])
        ->assertOk()->assertJsonPath('ready', true);
    $invalid = array_replace($sample, ['FZ' => '-1', 'GN' => '15']);
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $invalid])])
        ->assertOk()->assertJsonPath('ready', false)->assertJsonCount(2, 'errors')
        ->assertJsonPath('errors.0.field', 'Hand 12 · weight')->assertJsonPath('errors.1.field', 'Hand 12 · defect 5');
});

test('an archived farm code rejects the entire inspection workbook', function () {
    $other = inspectionFarm($this->org, '008');
    $this->put(route('directory.archive', [$this->org, 'operational-sites', $other]), ['archived' => true])->assertSessionHasNoErrors();
    $rows = [5 => $this->sample, 6 => array_replace($this->sample, ['C' => '0400801037'])];
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook($rows)])
        ->assertOk()->assertJsonPath('ready', false)->assertJsonPath('samples', 2)->assertJsonPath('errors.0.row', 6)
        ->assertJsonPath('canManageCatalog', false)->assertJsonPath('errors.0.reason', fn ($message) => str_contains($message, 'archived'));
});

test('an inspection box resolves to the parent farm when several sub-farms share its box marking', function () {
    $this->farm->subFarms()->createMany([['name' => 'North parcel'], ['name' => 'South parcel']]);
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $this->sample])])
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('samples', 1);
});

test('uploaders can revisit rejected rows and corrected previews only in their own history', function () {
    $bad = array_replace($this->sample, ['C' => '1109901037']);
    $rejected = $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([8 => $bad])])
        ->assertOk()->json('previewId');
    $clean = $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $this->sample])])
        ->assertOk()->json('previewId');
    $history = route('inspection-upload.history', $this->org);
    $detail = route('inspection-upload.detail', [$this->org, $rejected]);
    $this->get($history)->assertInertia(fn (AssertableInertia $page) => $page->has('rows.data', 2)->where('rows.data.0.id', $clean));
    $this->get($detail)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('preview.samples', 1)->where('preview.errors.0.row', 8)->where('preview.errors.0.field', 'Phcode'));
    $foreign = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    app(ConfigureOrganizationRoles::class)->handle($foreign, $this->admin);
    $this->put(route('organizations.activate', $foreign));
    $this->get($detail)->assertNotFound();
    $this->get(route('inspection-upload.detail', [$foreign, $rejected]))->assertNotFound();
    $other = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $other);
    $this->actingAs($other)->put(route('organizations.activate', $this->org));
    $this->get($history)->assertInertia(fn (AssertableInertia $page) => $page->has('rows.data', 0));
    $this->get($detail)->assertNotFound();
});

test('file-level inspection rejections are retained for ninety days', function () {
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([], true)])->assertUnprocessable();
    $url = route('inspection-upload.history', $this->org);
    $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->has('rows.data', 1)->where('rows.data.0.samples', 0));
    $this->travel(91)->days();
    $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->has('rows.data', 0));
    $this->artisan('inspection-previews:prune')->assertSuccessful();
    $this->assertDatabaseCount('inspection_previews', 0);
});

test('the downloadable v2 template looks up farm names by text code and previews only the inspection sheet', function () {
    // The round trip opens and writes the styled workbook twice in one PHP process.
    $previousLimit = ini_set('memory_limit', '256M');
    try {
        $foreign = Organization::factory()->create();
        inspectionFarm($foreign, '099');
        $archived = inspectionFarm($this->org, '009');
        $archived->delete();
        $this->get(route('inspection-upload.template', $foreign))->assertNotFound();
        $response = $this->get(route('inspection-upload.template', $this->org))->assertDownload();
        $disposition = $response->headers->get('Content-Disposition');
        expect($disposition)->toMatch('/filename=pre-departure-inspection-v2_2027-01-03_12-00-00\.xlsx$/');
        expect($this->get(route('inspection-upload.template', $this->org))->assertDownload()->headers->get('Content-Disposition'))->toBe($disposition);
        $file = UploadedFile::fake()->create('template.xlsx');
        file_put_contents($file->getPathname(), $response->streamedContent());
        $book = IOFactory::load($file->getPathname());
        expect($book->getSheetNames())->toBe(['Pre-departure', 'Growers'])
            ->and($book->getSheet(1)->rangeToArray('A2:B2')[0])->toBe(['007', $this->farm->name])
            ->and($book->getSheet(1)->getHighestDataRow())->toBe(2);
        $sheet = $book->getSheet(0);
        expect($sheet->getCell('E2')->getValue())->toBe('Farm Name')
            ->and($sheet->getCell('C5')->getCalculatedValue())->toBe('');
        foreach (array_diff_key($this->sample, ['B' => true]) as $column => $value) {
            $sheet->setCellValueExplicit(($column === 'C' ? 'B' : $column).'5', $column === 'C' ? $value.'5' : $value, DataType::TYPE_STRING);
        }
        Calculation::getInstance($book)->clearCalculationCache();
        expect($sheet->getCell('C5')->getFormattedValue())->toBe('2027-01-03');
        expect($sheet->getCell('D5')->getCalculatedValue())->toBe('007')
            ->and($sheet->getCell('G5')->getCalculatedValue())->toBe('04')
            ->and((int) $sheet->getCell('H5')->getCalculatedValue())->toBe(7)
            ->and((int) $sheet->getCell('F5')->getCalculatedValue())->toBe(5);
        expect($sheet->getCell('E5')->getCalculatedValue())->toBe($this->farm->name);
        expect($sheet->getCell('O5')->getCalculatedValue())->toBe('Demo consignee')
            ->and($sheet->getCell('P5')->getCalculatedValue())->toBe('Demo market')
            ->and($sheet->getCell('M5')->getFormattedValue())->toBe('6');
        (new Xlsx($book))->setPreCalculateFormulas(false)->save($file->getPathname());
        $book->disconnectWorksheets();
        $this->postJson($this->url, $this->selection + ['workbook' => $file])
            ->assertOk()->assertJsonPath('errors', [])->assertJsonPath('ready', true)->assertJsonPath('samples', 1);
        $this->travelTo(new DateTimeImmutable('2028-01-01'));
        $this->postJson($this->url, $this->selection + ['workbook' => $file])->assertUnprocessable()
            ->assertJsonValidationErrors('week');
    } finally {
        unset($sheet, $book, $response);
        gc_collect_cycles();
        ini_set('memory_limit', $previousLimit);
    }
});

test('confirmation is private until saved, final, tenant scoped and atomic across conflicting previews', function () {
    $rows = [5 => $this->sample, 6 => array_replace($this->sample, ['C' => '0500701037', 'V' => '', 'W' => '', 'T' => 30])];
    $upload = fn (array $rows) => $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook($rows)])->assertOk();
    $upload([5 => $rows[5], 6 => array_replace($rows[5], ['L' => '19'])])->assertJsonPath('ready', false);
    $first = $upload($rows)->assertJsonPath('ready', true)->json('previewId');
    $other = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $other);
    $this->actingAs($other)->put(route('organizations.activate', $this->org));
    $this->post(route('inspection-upload.confirm', [$this->org, $first]))->assertNotFound();
    $late = $upload([5 => $rows[5], 6 => array_replace($rows[6], ['C' => '0600701037'])])->json('previewId');
    $this->actingAs($this->admin);
    $confirm = route('inspection-upload.confirm', [$this->org, $first]);
    $this->post($confirm)->assertRedirect();
    $saved = DB::table('inspection_submissions')->sole()->id;
    $this->assertDatabaseHas('workbook_import_runs', ['workflow' => 'inspection', 'status' => 'confirmed']);
    $this->post($confirm)->assertRedirect(route('inspection-upload.submission', [$this->org, $saved]));
    $this->actingAs($other);
    $this->post(route('inspection-upload.confirm', [$this->org, $late]))->assertSessionHasErrors('confirmation');
    $this->assertDatabaseCount('inspection_boxes', 2);
    expect(DB::table('inspection_boxes')->distinct()->pluck('customer_id')->all())->toBe([$this->org->customers()->sole()->id]);
    $upload($rows)->assertJsonPath('ready', false)->assertJsonCount(2, 'errors');
    $this->get(route('inspection-upload.submission', [$this->org, $saved]))->assertInertia(fn (AssertableInertia $p) => $p->has('boxes', 2));
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $p) => $p->where('inspectionMetrics.score', 50)->where('inspectionMetrics.defects.0.code', 'UW')
        ->where('inspectionMetrics.farms', [['code' => '007', 'name' => $this->farm->name]]));
    $report = route('inspection-upload.report', $this->org);
    $this->get($report.'?week=all&farm=007')->assertInertia(fn (AssertableInertia $p) => $p->where('report.rows.0.boxes', 2)->where('report.rows.0.affected', 1)->where('report.rows.0.occurrences', 15)->has('report.boxes.data', 2));
    $this->get($report.'?week=2026-W01')->assertInertia(fn (AssertableInertia $p) => $p->where('report.score', null));
    $foreign = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    app(ConfigureOrganizationRoles::class)->handle($foreign, $other);
    $this->put(route('organizations.activate', $foreign));
    $this->get(route('inspection-upload.submission', [$foreign, $saved]))->assertNotFound();
    $this->get(route('inspection-upload.report', $foreign))->assertInertia(fn (AssertableInertia $p) => $p->where('report.score', null)->has('report.rows', 0));
});

test('a calculated packer code requires an eleventh digit between one and nine', function () {
    $row = array_replace($this->sample, ['C' => '0400701037X', 'F' => '=RIGHT(C5,1)']);
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $row])])
        ->assertOk()->assertJsonPath('ready', false)
        ->assertJsonPath('errors.0.row', 5)->assertJsonPath('errors.0.field', 'Packer Code');
});

test('the dashboard trends eight reporting weeks with equal box weighting and isolated farm filters', function () {
    $this->travelTo(new DateTimeImmutable('2027-01-07 12:00 Asia/Manila'));
    $anotherFarm = inspectionFarm($this->org, '008');
    $foreign = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    $foreignFarm = inspectionFarm($foreign, '007');
    foreach ([
        [$this->farm, '2026-W46', '11157', [10]],
        [$this->farm, '2026-W51', '12207', [0]],
        [$this->farm, '2026-W53', '01037', [70, 90, 100]],
        [$anotherFarm, '2026-W53', '01037', [40]],
        [$this->farm, '2027-W01', '01107', [85]],
        [$foreignFarm, '2026-W53', '01037', [0]],
    ] as [$farm, $week, $date, $scores]) {
        $submission = DB::table('inspection_submissions')->insertGetId([
            'organization_id' => $farm->organization_id, 'user_id' => $this->admin->id,
            'reporting_week' => $week, 'filename' => 'trend-fixture.xlsx', 'created_at' => now(),
        ]);
        foreach ($scores as $index => $score) {
            $occurrences = match (true) {
                $farm->id === $foreignFarm->id => 99,
                $farm->id === $anotherFarm->id => 5,
                $week === '2026-W53' => 2,
                $week === '2026-W46' => 4,
                $week === '2026-W51' => 1,
                default => 3,
            };
            $boxId = DB::table('inspection_boxes')->insertGetId([
                'organization_id' => $farm->organization_id, 'submission_id' => $submission,
                'farm_id' => $farm->id, 'farm_code' => $farm->code,
                'box_code' => sprintf('04%s%s%d', $farm->code, $date, $index + 1),
                'score' => $score, 'occurrences' => $occurrences, 'sample' => '[]',
            ]);
            DB::table('inspection_box_defects')->insert([
                'box_id' => $boxId, 'code' => $farm->id === $anotherFarm->id ? 'NB' : 'UW', 'occurrences' => $occurrences,
            ]);
        }
    }

    $this->get(route('dashboard', ['week' => 'all']))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('inspectionMetrics.weeklyTrend', 8)
        ->where('inspectionMetrics.weeklyTrend.0', ['week' => '2026-W47', 'score' => null, 'boxes' => 0])
        ->where('inspectionMetrics.weeklyTrend.4', ['week' => '2026-W51', 'score' => 0, 'boxes' => 1])
        ->where('inspectionMetrics.weeklyTrend.5', ['week' => '2026-W52', 'score' => null, 'boxes' => 0])
        ->where('inspectionMetrics.weeklyTrend.6', ['week' => '2026-W53', 'score' => 75, 'boxes' => 4])
        ->where('inspectionMetrics.weeklyTrend.7', ['week' => '2027-W01', 'score' => 85, 'boxes' => 1])
        ->has('inspectionMetrics.defectTrend', 2)
        ->where('inspectionMetrics.defectTrend.0.code', 'UW')
        ->where('inspectionMetrics.defectTrend.0.counts', [0, 0, 0, 0, 1, 0, 6, 3])
        ->where('inspectionMetrics.defectTrend.1.code', 'NB')
        ->where('inspectionMetrics.defectTrend.1.counts', [0, 0, 0, 0, 0, 0, 5, 0]));
    $this->get(route('dashboard', ['farm' => '007', 'week' => '2026-W53']))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('inspectionMetrics.weeklyTrend.0', ['week' => '2026-W46', 'score' => 10, 'boxes' => 1])
        ->where('inspectionMetrics.weeklyTrend.7', ['week' => '2026-W53', 'score' => 86.67, 'boxes' => 3])
        ->has('inspectionMetrics.farmRankings', 2)
        ->where('inspectionMetrics.farmRankings.0.farmId', $this->farm->id)
        ->where('inspectionMetrics.farmRankings.0.score', 86.67)
        ->where('inspectionMetrics.farmRankings.0.boxes', 3)
        ->where('inspectionMetrics.farmRankings.1.farmId', $anotherFarm->id)
        ->where('inspectionMetrics.farmRankings.1.score', 40)
        ->has('inspectionMetrics.defectTrend', 1)
        ->where('inspectionMetrics.defectTrend.0.counts', [4, 0, 0, 0, 0, 1, 0, 6]));
    $this->get(route('inspection-upload.report', [$this->org, 'farm' => '007', 'week' => '2026-W53']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('report.score', 86.67)->missing('report.weeklyTrend'));
    $this->get(route('dashboard', ['week' => '2027-W53']))->assertSessionHasErrors('week');
});

test('the demo example downloads with ten uploadable boxes and is unavailable in live organizations', function () {
    $url = route('inspection-upload.sample', $this->org).'?year=2026&week=53';
    $this->get($url)->assertNotFound();
    $this->org->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    $this->get(route('inspection-upload.template', $this->org))->assertNotFound();
    $this->org->productSpecifications()->update(['pack_type' => 'HP', 'packs_per_box' => 9]);
    inspectionFarm($this->org, '008');
    $file = UploadedFile::fake()->create('sample.xlsx');
    $download = $this->get($url)->assertDownload();
    $disposition = $download->headers->get('Content-Disposition');
    expect($disposition)->toMatch('/filename=sample-inspection_2027-01-03_12-00-00\.xlsx$/');
    expect($this->get($url)->assertDownload()->headers->get('Content-Disposition'))->toBe($disposition);
    file_put_contents($file->getPathname(), $download->streamedContent());
    $book = IOFactory::load($file->getPathname());
    try {
        $sheet = $book->getSheet(0);
        expect($sheet->getPaneTopLeftCell())->toBe('C5')
            ->and($sheet->getSelectedCells())->toBe('A1')
            ->and($sheet->getProtection()->getSheet())->toBeTrue()
            ->and($book->getSheet(1)->getSheetState())->toBe(Worksheet::SHEETSTATE_HIDDEN);
        foreach (['A5', 'B5', 'F5', 'L5', 'Q5', 'W14', 'B15'] as $cell) {
            expect($sheet->getStyle($cell)->getProtection()->getLocked())->not->toBe(Protection::PROTECTION_UNPROTECTED);
        }
        $codes = array_map(fn (int $row) => $sheet->getCell("B{$row}")->getValue(), range(5, 14));
        expect(array_unique($codes))->toHaveCount(10);
        $farmCodes = array_values(array_unique(array_map(fn (string $code) => substr($code, 2, 3), $codes)));
        sort($farmCodes);
        expect($farmCodes)->toBe(['007', '008']);
        foreach (range(5, 14) as $row) {
            expect((string) $sheet->getCell("M{$row}")->getCalculatedValue())->toBe('9');
            $packerCode = substr((string) $sheet->getCell("B{$row}")->getValue(), -1);
            expect($packerCode)->toMatch('/^[1-9]$/D')
                ->and((string) $sheet->getCell("F{$row}")->getCalculatedValue())->toBe($packerCode);
            foreach (range(0, 11) as $hand) {
                $column = 17 + $hand * 15;
                $values = array_map(fn (int $offset) => $sheet->getCell([$column + $offset, $row])->getValue(), [0, 1, 2, 3, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14]);
                if ($hand >= 9) {
                    expect($values)->toBe(array_fill(0, 14, null));

                    continue;
                }
                [$weight, $calibration, $length, $fingers] = $values;
                expect($weight)->toBeGreaterThan(0)
                    ->and($calibration)->toBeGreaterThan(0)->and($length)->toBeGreaterThan(0)
                    ->and($fingers)->toBeGreaterThan(0);
                $codesOnHand = [];
                $affectedFingers = 0;
                foreach (array_chunk(array_slice($values, 4), 2) as [$defect, $count]) {
                    if ($defect === null) {
                        expect($count)->toBeNull();

                        continue;
                    }
                    expect($codesOnHand)->not->toContain($defect);
                    $codesOnHand[] = $defect;
                    $affectedFingers += $count;
                    if (in_array($defect, ['UW', 'SGRT', 'UC', 'OC'], true)) {
                        expect($count)->toBe($fingers);
                    } else {
                        expect($count)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(3);
                    }
                }
                expect($affectedFingers)->toBeLessThanOrEqual($fingers);
            }
        }
    } finally {
        $book->disconnectWorksheets();
    }
    $id = $this->postJson($this->url, $this->selection + ['workbook' => $file])->assertOk()->assertJsonPath('ready', true)->assertJsonPath('samples', 10)->json('previewId');
    $this->assertDatabaseCount('inspection_boxes', 0);
    $this->post(route('inspection-upload.confirm', [$this->org, $id]))->assertRedirect();
    $this->assertDatabaseCount('inspection_boxes', 10);
    foreach (DB::table('inspection_boxes')->pluck('sample') as $sample) {
        $box = json_decode($sample, true, flags: JSON_THROW_ON_ERROR);
        expect($box['packer'])->toBe(substr($box['code'], -1));
    }
});

test('only current Class A assignments in the active organization can be confirmed', function () {
    $foreign = Organization::factory()->create();
    $customer = $foreign->customers()->create(['name' => 'Foreign Example']);
    $item = ProductSpecification::factory()->for($foreign)->create(['grade' => 'A']);
    $market = DB::table('markets')->insertGetId(['organization_id' => $foreign->id, 'name' => 'Foreign Market']);
    DB::table('customer_product_specifications')->insert(['organization_id' => $foreign->id, 'customer_id' => $customer->id, 'market_id' => $market, 'product_specification_id' => $item->id]);
    $foreignSelection = array_key_first(InspectionCatalog::options($foreign));
    $upload = fn (array $row) => $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $row])])->assertOk();
    $upload(array_replace($this->sample, ['A' => $foreignSelection]))->assertJsonPath('ready', false)->assertJsonPath('errors.0.field', 'Product selection');
    $preview = $upload($this->sample)->assertJsonPath('ready', true)->json('previewId');
    $this->org->productSpecifications()->update(['grade' => 'B']);
    $this->post(route('inspection-upload.confirm', [$this->org, $preview]))->assertSessionHasErrors('confirmation');
    $upload($this->sample)->assertJsonPath('ready', false);
    $this->assertDatabaseCount('inspection_boxes', 0);
});

test('inspection uploads keep January 3 and 4 in separate ISO reporting years during the first week of 2027', function () {
    $this->travelTo(new DateTimeImmutable('2027-01-04 00:00:00 Asia/Manila'));
    foreach ([
        ['2027-01-03', '0400701037', '2026-W53'],
        ['2027-01-04', '0400701041', '2027-W01'],
    ] as [$date, $code, $week]) {
        $row = array_replace($this->sample, ['B' => $date, 'C' => $code]);
        $preview = $this->postJson($this->url, ['workbook' => inspectionWorkbook([5 => $row])])
            ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('reportingWeek', $week);
        $this->post(route('inspection-upload.confirm', [$this->org, $preview->json('previewId')]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('inspection_submissions', [
            'organization_id' => $this->org->id, 'preview_id' => $preview->json('previewId'), 'reporting_week' => $week,
        ]);
    }
});

test('staff can confirm a preview during the next Manila week and older previews expire at the following Monday', function () {
    $this->travelTo(new DateTimeImmutable('2027-01-03 15:59:59 UTC'));
    $upload = fn (array $rows) => $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook($rows)])
        ->assertOk()->assertJsonPath('ready', true)->json('previewId');
    $saved = $upload([5 => $this->sample]);
    $this->post(route('inspection-upload.confirm', [$this->org, $saved]))->assertSessionHasNoErrors();
    $pending = $upload([5 => array_replace($this->sample, ['C' => '0500701037']), 6 => array_replace($this->sample, ['C' => '0600701037'])]);
    $older = $upload([5 => array_replace($this->sample, ['C' => '0700701037'])]);
    $this->travelTo(new DateTimeImmutable('2027-01-03 16:00:00 UTC'));
    $this->post(route('inspection-upload.confirm', [$this->org, $pending]))
        ->assertSessionHasNoErrors();
    $upload([5 => array_replace($this->sample, ['C' => '0800701037'])]);
    $this->get(route('inspection-upload.show', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->where('weeks', ['2027-W01', '2026-W53']));
    $this->travelTo(new DateTimeImmutable('2027-01-10 16:00:00 UTC'));
    $this->post(route('inspection-upload.confirm', [$this->org, $older]))
        ->assertSessionHasErrors(['confirmation' => 'Week 2026-W53 is not open for inspection uploads (Asia/Manila).']);
    $this->postJson($this->url, ['workbook' => inspectionWorkbook([5 => $this->sample])])
        ->assertUnprocessable()->assertJsonValidationErrors('week');
    $submission = DB::table('inspection_submissions')->where('preview_id', $saved)->soleValue('id');
    $this->post(route('inspection-upload.confirm', [$this->org, $saved]))->assertRedirect(route('inspection-upload.submission', [$this->org, $submission]));
    $this->assertDatabaseCount('inspection_submissions', 2);
    $this->assertDatabaseCount('inspection_boxes', 3);
});

test('managers can raise multiple internal issues from a closed farm inspection report', function () {
    $moreDefects = array_replace($this->sample, [
        'C' => '0500701037', 'V' => 'NS', 'W' => '2', 'X' => 'KC', 'Y' => '5', 'AI' => '15', 'AK' => 'NS', 'AL' => '1',
    ]);
    $preview = $this->postJson($this->url, ['workbook' => inspectionWorkbook([5 => $this->sample, 6 => $moreDefects])])
        ->assertOk()->assertJsonPath('ready', true)->json('previewId');
    $this->post(route('inspection-upload.confirm', [$this->org, $preview]))->assertSessionHasNoErrors();
    $parameters = [$this->org, '2026-W53', $this->farm];
    $create = route('issues.inspection.create', $parameters);
    $store = route('issues.inspection.store', $parameters);
    $report = route('inspection-upload.report', [$this->org, 'week' => '2026-W53']);
    $issue = ['operational_site_id' => $this->farm->id, 'category' => 'Other', 'severity' => 'Major',
        'description' => 'Several sampled boxes had underweight hands.'];

    $this->travelTo(new DateTimeImmutable('2027-01-03 15:59:59 UTC'));
    $this->get($report)->assertInertia(fn (AssertableInertia $page) => $page->where('canRaiseIssue', false));
    $this->get($create)->assertNotFound();
    $this->post($store, $issue)->assertNotFound();

    $this->travelTo(new DateTimeImmutable('2027-01-03 16:00:00 UTC'));
    $this->get($report)->assertInertia(fn (AssertableInertia $page) => $page->where('canRaiseIssue', true)->where('report.rows.0.farm_id', $this->farm->id));
    $this->get($create)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('farmWeek.week', '2026-W53')->where('sites.0.id', $this->farm->id)
        ->has('farmWeek.defects', 3)
        ->where('farmWeek.defects.0.code', 'NS')->where('farmWeek.defects.0.handOccurrences', 2)->where('farmWeek.defects.0.fingerCount', 3)
        ->where('farmWeek.defects.1.code', 'UW')->where('farmWeek.defects.1.handOccurrences', 1)->where('farmWeek.defects.1.fingerCount', 15)
        ->where('farmWeek.defects.2.code', 'KC')->where('farmWeek.defects.2.handOccurrences', 1)->where('farmWeek.defects.2.fingerCount', 5));
    $this->post($store, $issue + ['source_defect_codes' => ['INVALID']])->assertSessionHasErrors(['custom_category', 'source_defect_codes.0']);
    $this->post($store, $issue + ['custom_category' => 'Weight checks', 'source_defect_codes' => ['NS', 'NS']])
        ->assertSessionHasErrors('source_defect_codes.1');
    $emptyFarm = inspectionFarm($this->org, '008');
    $this->get(route('issues.inspection.create', [$this->org, '2026-W53', $emptyFarm]))->assertNotFound();
    $this->post($store, array_replace($issue, ['operational_site_id' => $emptyFarm->id]))->assertSessionHasErrors('operational_site_id');
    $foreignFarm = inspectionFarm(Organization::factory()->create(), '007');
    $this->post(route('issues.inspection.store', [$this->org, '2026-W53', $foreignFarm]), $issue)->assertNotFound();

    $this->post($store, $issue + ['custom_category' => 'Weight checks', 'source_defect_codes' => ['NS', 'UW']])->assertSessionHasNoErrors();
    $saved = DB::table('operational_issues')->sole();
    $this->get(route('issues.show', [$this->org, $saved->id]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('issue.source_reporting_week', '2026-W53')->where('sourceDefectCodes', ['NS', 'UW'])
        ->where('issue.custom_category', 'Weight checks')->where('reportFarmCode', '007')
        ->where('history.0.details.reporting_week', '2026-W53')->where('history.0.details.defect_codes', ['NS', 'UW']));
    DB::table('operational_issues')->where('id', $saved->id)->update(['source_defect_codes' => null, 'source_defect_code' => 'UW']);
    $this->get(route('issues.show', [$this->org, $saved->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('sourceDefectCodes', ['UW']));
    $this->post($store, array_replace($issue, [
        'category' => 'Process Compliance', 'severity' => 'Minor', 'description' => 'The packing checklist was incomplete.',
    ]))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('operational_issues', ['category' => 'Process Compliance', 'custom_category' => null]);
    $this->assertDatabaseCount('operational_issues', 2);
    $this->assertDatabaseCount('inspection_weekly_publications', 0);

    $encoder = User::factory()->create();
    $encoder->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $encoder->assignRole('Encoder');
    $this->actingAs($encoder)->put(route('organizations.activate', $this->org));
    $this->get($report)->assertInertia(fn (AssertableInertia $page) => $page->where('canRaiseIssue', false));
    $this->get($create)->assertForbidden();
    $this->post($store, $issue)->assertForbidden();

    $systemAdministrator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $systemAdministrator->id]);
    $this->actingAs($systemAdministrator)->put(route('organizations.activate', $this->org))->assertRedirect();
    $this->get($report)->assertInertia(fn (AssertableInertia $page) => $page->where('canRaiseIssue', true));
    $this->get($create)->assertInertia(fn (AssertableInertia $page) => $page->where('farmWeek.farmId', $this->farm->id));
    $this->post($store, array_replace($issue, ['category' => 'Equipment Issues']))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('operational_issues', [
        'organization_id' => $this->org->id, 'operational_site_id' => $this->farm->id,
        'source_reporting_week' => '2026-W53', 'reported_by' => $systemAdministrator->id,
    ]);
});

test('only system administrators may backfill past ISO weeks of 2026 and future weeks remain closed', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-14 12:00 Asia/Manila'));
    $upload = fn (string $date, string $code) => $this->postJson($this->url, [
        'workbook' => inspectionWorkbook([5 => array_replace($this->sample, ['C' => $code, 'B' => $date])]),
    ]);
    $upload('2025-12-29', '0400712291')->assertUnprocessable()
        ->assertJsonPath('errors.week.0', 'Week 2026-W01 is not open for inspection uploads (Asia/Manila).');
    $staff = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $staff->id]);
    $this->actingAs($staff)->put(route('organizations.activate', $this->org))->assertRedirect();
    $upload('2025-12-22', '0400712221')->assertUnprocessable()->assertJsonValidationErrors('week');
    $upload('2026-12-28', '0400712281')->assertUnprocessable()->assertJsonValidationErrors('week');
    $this->postJson($this->url, ['workbook' => inspectionWorkbook([
        5 => array_replace($this->sample, ['C' => '0400712291', 'B' => '2025-12-29']),
        6 => array_replace($this->sample, ['C' => '0400701051', 'B' => '2026-01-05']),
    ])])->assertOk()->assertJsonPath('ready', false)->assertJsonPath('errors.0.row', 6)
        ->assertJsonPath('errors.0.reason', 'The box packing date must fall within week 1 of 2026.');
    $preview = $upload('2025-12-29', '0400712291')->assertOk()->assertJsonPath('ready', true)
        ->assertJsonPath('reportingWeek', '2026-W01')->json('previewId');
    $staff->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $staff->assignRole('Encoder');
    DB::table('system_administrators')->where('user_id', $staff->id)->delete();
    $this->post(route('inspection-upload.confirm', [$this->org, $preview]))->assertSessionHasErrors('confirmation');
    $this->assertDatabaseCount('inspection_boxes', 0);
    DB::table('system_administrators')->insert(['user_id' => $staff->id]);
    $this->post(route('inspection-upload.confirm', [$this->org, $preview]))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('inspection_submissions', ['reporting_week' => '2026-W01']);
    expect(json_decode(DB::table('inspection_boxes')->soleValue('sample'), true)['date'])->toBe('2025-12-29');
});

test('inspection backfills include elapsed weeks of the current reporting year only for system administrators', function () {
    $this->travelTo(new DateTimeImmutable('2027-01-17 16:00:00 UTC'));
    $show = route('inspection-upload.show', $this->org);
    $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('weeks', ['2027-W03', '2027-W02']));

    $administrator = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $administrator->id]);
    $this->actingAs($administrator)->put(route('organizations.activate', $this->org))->assertRedirect();
    $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page
        ->has('weeks', 56)->where('weeks.0', '2027-W03')->where('weeks.2', '2027-W01')
        ->where('weeks.3', '2026-W53')->where('weeks.55', '2026-W01'));
});

test('the system administrator can generate and upload samples for a selected historical week outside the demo', function () {
    $staff = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $staff->id]);
    $this->actingAs($staff)->put(route('organizations.activate', $this->org))->assertRedirect();
    $this->get(route('inspection-upload.show', $this->org))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('demo', false)->where('canDownloadSample', true)->where('weeks.0', '2026-W53'));

    $route = route('inspection-upload.sample', $this->org);
    $this->get($route.'?year=2027&week=1')->assertSessionHasErrors('week');
    $download = $this->get($route.'?year=2026&week=1')->assertDownload();
    $file = UploadedFile::fake()->create('historical-sample.xlsx');
    file_put_contents($file->getPathname(), $download->streamedContent());

    $response = $this->postJson($this->url, ['year' => 2026, 'week' => 1, 'workbook' => $file])
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('samples', 10);
    $this->post(route('inspection-upload.confirm', [$this->org, $response->json('previewId')]))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('inspection_submissions', ['reporting_week' => '2026-W01']);
});

test('sample downloads favor farms with fewer saved boxes in the organization and download week', function () {
    $this->org->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    $otherFarm = inspectionFarm($this->org, '008');
    $foreignFarm = inspectionFarm(Organization::factory()->create(), '008');
    foreach ([[$this->farm, '2026-W53', '01037'], [$otherFarm, '2026-W52', '12277'], [$foreignFarm, '2026-W53', '01037']] as [$farm, $week, $date]) {
        $submissionId = DB::table('inspection_submissions')->insertGetId([
            'organization_id' => $farm->organization_id, 'user_id' => $this->admin->id,
            'filename' => 'saved-sample.xlsx', 'reporting_week' => $week, 'created_at' => now(),
        ]);
        DB::table('inspection_boxes')->insert(array_map(fn (int $index): array => [
            'organization_id' => $farm->organization_id, 'submission_id' => $submissionId,
            'farm_id' => $farm->id, 'farm_code' => $farm->code,
            'box_code' => sprintf('%02d%s%s1', $index, $farm->code, $date),
            'occurrences' => 0, 'score' => 100, 'sample' => '[]',
        ], range(4, 11)));
    }

    $download = $this->get(route('inspection-upload.sample', $this->org).'?year=2026&week=53')->assertDownload();
    $file = UploadedFile::fake()->create('sample.xlsx');
    file_put_contents($file->getPathname(), $download->streamedContent());
    $book = IOFactory::load($file->getPathname());
    try {
        $sheet = $book->getSheet(0);
        $codes = array_map(fn (int $row): string => $sheet->getCell("B{$row}")->getValue(), range(5, 14));
        $counts = array_count_values(array_map(fn (string $code): string => substr($code, 2, 3), $codes));
        expect($codes)->toHaveCount(10)->and(array_unique($codes))->toHaveCount(10)
            ->and($counts['008'])->toBeGreaterThanOrEqual(8);
    } finally {
        $book->disconnectWorksheets();
    }
});

test('the database defect catalog controls counting and report names and keeps retired results readable', function () {
    DB::table('inspection_defects')->insert(['code' => 'TEST', 'name' => 'Test whole-hand defect', 'counts_all_fingers' => true]);
    $upload = fn (array $row) => $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $row])]);
    $row = array_replace($this->sample, ['V' => 'TEST']);
    $upload(array_replace($row, ['W' => '1']))->assertOk()->assertJsonPath('ready', false)
        ->assertJsonPath('errors.0.reason', 'For TEST, enter the number of fingers in the hand.');
    $ready = $upload($row)->assertOk()->assertJsonPath('ready', true)->json('previewId');
    DB::table('inspection_defects')->where('code', 'TEST')->update(['active' => false]);
    $this->post(route('inspection-upload.confirm', [$this->org, $ready]))->assertSessionHasErrors('confirmation');
    $this->assertDatabaseCount('inspection_boxes', 0);

    DB::table('inspection_defects')->where('code', 'TEST')->update(['active' => true]);
    $this->post(route('inspection-upload.confirm', [$this->org, $ready]))->assertSessionHasNoErrors();
    DB::table('inspection_defects')->where('code', 'TEST')->update(['active' => false, 'name' => 'Renamed defect']);
    $upload(array_replace($row, ['C' => '0500701037']))->assertOk()->assertJsonPath('ready', false)
        ->assertJsonPath('errors.0.reason', 'Unknown defect code TEST.');
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('inspectionMetrics.defects.0.code', 'TEST')
        ->where('inspectionMetrics.defects.0.name', 'Renamed defect'));
});

test('the seeded whole-hand defects require the full finger count', function (string $code) {
    $row = array_replace($this->sample, ['V' => $code]);
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => array_replace($row, ['W' => '14'])])])
        ->assertOk()->assertJsonPath('ready', false)
        ->assertJsonPath('errors.0.reason', "For {$code}, enter the number of fingers in the hand.");
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $row])])
        ->assertOk()->assertJsonPath('ready', true);
})->with(['SGRT', 'UC', 'OC']);

test('multipart upload errors stay in JSON and identify duplicate box rows on the preview page', function () {
    $row = $this->sample;
    $file = inspectionWorkbook([5 => $row]);
    $payload = ['workbook' => $file];
    $headers = ['Accept' => 'text/html', 'Referer' => $this->url];

    $id = $this->post($this->url, $payload, $headers)
        ->assertOk()->assertJsonPath('ready', true)->json('previewId');
    $this->post(route('inspection-upload.confirm', [$this->org, $id]))->assertSessionHasNoErrors();
    $submissionId = DB::table('inspection_submissions')->soleValue('id');

    $this->post($this->url, $payload, $headers)
        ->assertOk()->assertJsonPath('ready', false)->assertJsonPath('errors.0.row', 5)
        ->assertJsonPath('errors.0.reason', "Box {$row['C']} was already inspected in this organization.")
        ->assertJsonPath('errors.0.submissionId', $submissionId);
    $this->post($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $row, 6 => $row])], $headers)
        ->assertOk()->assertJsonPath('ready', false)->assertJsonPath('errors.0.row', 5)
        ->assertJsonPath('errors.1.row', 6)->assertJsonPath('errors.0.reason', "Box {$row['C']} appears in rows 5, 6.");
    $this->post($this->url, array_replace($payload, ['year' => 2025]), $headers)
        ->assertOk()->assertJsonPath('errors.0.submissionId', $submissionId);
    $this->post($this->url, ['year' => 2026, 'week' => 51, 'workbook' => inspectionWorkbook([
        1 => ['B' => 'Week', 'C' => '2026-W52'],
        5 => array_replace($row, ['B' => '=DATE(2027,1,3)']),
    ])], $headers)->assertOk()->assertJsonPath('reportingWeek', '2026-W53')
        ->assertJsonPath('errors.0.submissionId', $submissionId);
    $this->post($this->url, [], $headers)->assertUnprocessable()->assertJsonValidationErrors('workbook');
    $this->assertDatabaseCount('inspection_boxes', 1);
});
