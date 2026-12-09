<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\OperationalSite;
use App\Models\OperationalSiteType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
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
    $rows = [2 => array_combine(range('B', 'P'), $headers), 3 => [], 4 => []];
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
    $this->org = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    $this->admin = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $this->admin);
    $this->farm = inspectionFarm($this->org, '007');
    $this->actingAs($this->admin)->put(route('organizations.activate', $this->org));
    $this->url = route('inspection-upload.preview', $this->org);
    $this->selection = ['year' => 2026, 'week' => 53];
    $this->sample = ['B' => '2027-01-03', 'C' => '0400701037', 'L' => '12.5', 'T' => '15', 'V' => 'UW', 'W' => '15'];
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

test('inspection preview reports field errors and rejects extra worksheets and invalid ISO weeks', function () {
    $row = array_replace($this->sample, ['B' => '2027-01-04', 'L' => '', 'V' => 'UNKNOWN', 'W' => '0']);
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([7 => $row])])
        ->assertOk()->assertJsonPath('ready', false)->assertJsonCount(4, 'errors');
    $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([], true)])
        ->assertUnprocessable()->assertJsonValidationErrors('workbook');
    $this->postJson($this->url, array_replace($this->selection, ['year' => 2025, 'workbook' => inspectionWorkbook([])]))
        ->assertUnprocessable()->assertJsonValidationErrors('week');
});

test('inspection preview enforces tenant farm workflow and dedicated internal permission', function () {
    $foreign = Organization::factory()->create();
    $this->postJson(route('inspection-upload.preview', $foreign))->assertNotFound();
    $member = User::factory()->create();
    $member->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $member->assignRole('Data Encoder');
    $this->actingAs($member)->put(route('organizations.activate', $this->org));
    $this->postJson($this->url)->assertForbidden();
    setPermissionsTeamId($this->org->id);
    $member->givePermissionTo('inspection.upload');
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

test('packing dates use the calendar year at upload independently of the reporting week', function (string $uploadedAt, bool $valid) {
    $this->travelTo(new DateTimeImmutable($uploadedAt));
    $sample = array_replace($this->sample, ['C' => '0400702292']);
    $response = $this->postJson($this->url, $this->selection + ['workbook' => inspectionWorkbook([5 => $sample])])
        ->assertOk()->assertJsonPath('ready', $valid);
    if (! $valid) {
        $response->assertJsonPath('errors.0.reason', fn ($reason) => str_contains($reason, '2027'));
    }
})->with([
    'last day of a common year' => ['2027-12-31 23:59:59 UTC', false],
    'first day of a leap year' => ['2028-01-01 00:00:00 UTC', true],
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

test('the downloadable v2 template looks up growers by text code and previews only the inspection sheet', function () {
    // The round trip opens and writes the styled workbook twice in one PHP process.
    $previousLimit = ini_set('memory_limit', '256M');
    try {
        $foreign = Organization::factory()->create();
        inspectionFarm($foreign, '099');
        $archived = inspectionFarm($this->org, '009');
        $archived->delete();
        $this->get(route('inspection-upload.template', $foreign))->assertNotFound();
        $response = $this->get(route('inspection-upload.template', $this->org))->assertDownload('pre-departure-inspection-v2.xlsx');
        $file = UploadedFile::fake()->create('template.xlsx');
        file_put_contents($file->getPathname(), $response->streamedContent());
        $book = IOFactory::load($file->getPathname());
        expect($book->getSheetNames())->toBe(['Pre-departure', 'Growers'])
            ->and($book->getSheet(1)->rangeToArray('A2:B2')[0])->toBe(['007', $this->farm->grower->name])
            ->and($book->getSheet(1)->getHighestDataRow())->toBe(2);
        $sheet = $book->getSheet(0);
        foreach ($this->sample as $column => $value) {
            $sheet->setCellValueExplicit($column.'5', $value, DataType::TYPE_STRING);
        }
        expect($sheet->getCell('E5')->getCalculatedValue())->toBe($this->farm->grower->name);
        (new Xlsx($book))->setPreCalculateFormulas(false)->save($file->getPathname());
        $book->disconnectWorksheets();
        $this->postJson($this->url, $this->selection + ['workbook' => $file])
            ->assertOk()->assertJsonPath('errors', [])->assertJsonPath('ready', true)->assertJsonPath('samples', 1);
    } finally {
        gc_collect_cycles();
        ini_set('memory_limit', $previousLimit);
    }
});
