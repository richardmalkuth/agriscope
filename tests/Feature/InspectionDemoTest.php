<?php

use App\Actions\InspectionCatalog;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\PublicDemoOrganizationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Modules\Inspections\Actions\InspectionDemoWorkbook as Demo;
use Modules\Inspections\Actions\InspectionWorkbookTemplate;
use Modules\Inspections\Actions\PreviewInspectionWorkbook;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->workbookMemoryLimit = ini_set('memory_limit', '256M');
});

afterEach(function () {
    gc_collect_cycles();
    ini_set('memory_limit', $this->workbookMemoryLimit);
});

test('verified public registrants enter only the designated demo with encoder access', function () {
    $foreign = Organization::factory()->create(['name' => 'AgriScope Demo']);
    $this->seed(PublicDemoOrganizationSeeder::class);
    $demo = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $demo->growers()->sole()->update(['code' => 'GROVE']);
    $this->seed(PublicDemoOrganizationSeeder::class);
    expect($demo->growers()->sole()->code)->toBe('GROVE');
    $options = InspectionCatalog::options($demo);
    expect($options)->toHaveCount(90)
        ->and(array_column($options, 'brand'))->toContain('Prism Orchard')
        ->and(array_column($options, 'consignee'))->toContain('Moonbend Imports')
        ->and(InspectionCatalog::options($foreign))->toBe([]);
    $this->post(route('register.store'), ['name' => 'Ari', 'email' => 'ari@example.test', 'password' => 'password', 'password_confirmation' => 'password', 'organization_id' => $foreign->id, 'demo_role' => 'Encoder', 'role' => 'Organization Administrator'])->assertRedirect();
    $user = User::whereEmail('ari@example.test')->sole();
    expect($user->organizations()->exists())->toBeFalse();
    $this->get(route('inspection-upload.show', $demo))->assertRedirect(route('verification.notice'));
    $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), ['id' => $user->id, 'hash' => sha1($user->email)]))->assertRedirect();
    $this->get(route('dashboard'))->assertOk()->assertSessionHas('active_organization_id', $demo->id);
    expect($user->organizations()->sole()->id)->toBe($demo->id);
    setPermissionsTeamId($demo->id);
    expect($user->getRoleNames()->all())->toBe(['Encoder']);
    $this->get(route('inspection-upload.show', $demo))->assertOk();
    $this->get(route('production.report.show', $demo))->assertOk();
    $this->get(route('customers.index', $demo))->assertForbidden();
    $this->put(route('organizations.activate', $foreign))->assertNotFound();
    $this->get(route('inspection-upload.show', $foreign))->assertNotFound();
    $this->get(route('platform.users.index'))->assertForbidden();
});

test('a public inspector can preview only unchanged samples issued to their account', function () {
    $this->seed(PublicDemoOrganizationSeeder::class);
    $demo = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $user = User::factory()->create(['demo_role' => 'Encoder']);
    $other = User::factory()->create(['demo_role' => 'Encoder']);
    setPermissionsTeamId($demo->id);
    foreach ([$user, $other] as $actor) {
        $actor->organizations()->attach($demo);
        $actor->assignRole('Encoder');
    }
    $this->actingAs($user)->put(route('organizations.activate', $demo))->assertRedirect();
    $response = $this->get(route('inspection-upload.sample', $demo))->assertDownload();
    $file = UploadedFile::fake()->createWithContent('sample.xlsx', $response->streamedContent());

    $this->actingAs($other)->put(route('organizations.activate', $demo))->assertRedirect();
    $this->postJson(route('inspection-upload.preview', $demo), ['workbook' => $file])
        ->assertUnprocessable()->assertJsonValidationErrors('workbook');
    $this->actingAs($user)->put(route('organizations.activate', $demo))->assertRedirect();
    $this->postJson(route('inspection-upload.preview', $demo), ['workbook' => $file])
        ->assertOk()->assertJsonPath('ready', true);
});

test('the blank demo protects formulas and rejects even a single input beyond its ten prepared rows', function () {
    $this->seed(PublicDemoOrganizationSeeder::class);
    $demo = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $file = tempnam(sys_get_temp_dir(), 'inspection-demo');
    $today = now('Asia/Manila');
    $year = (int) $today->format('o');
    $week = (int) $today->format('W');
    app(InspectionWorkbookTemplate::class)->write($demo, $file, $year, $week);
    $book = IOFactory::load($file);
    $sheet = $book->getSheet(0);
    expect($sheet->getFreezePane())->toBe('C5')
        ->and($sheet->getPaneTopLeftCell())->toBe('C5')
        ->and($sheet->getSelectedCells())->toBe('A1');
    $base = IOFactory::load(base_path('app-modules/inspections/resources/templates/pre-departure-v2.xlsx'));
    foreach (['A5', 'C14', 'L5', 'Q5', 'V14', 'AF14'] as $cell) {
        expect($sheet->getStyle($cell)->getFill()->getHashCode())
            ->toBe($base->getSheet(0)->getStyle($cell)->getFill()->getHashCode());
    }
    $base->disconnectWorksheets();
    expect($sheet->getHighestDataRow())->toBe(14)
        ->and($sheet->getProtection()->getPassword())->not->toBe('')
        ->and($book->getSheet(1)->getProtection()->getPassword())->not->toBe('')
        ->and($sheet->getCell('B5')->getValue())->toBeNull()
        ->and($sheet->getStyle('B14')->getProtection()->getLocked())->toBe(Protection::PROTECTION_UNPROTECTED)
        ->and($sheet->getStyle('C14')->getProtection()->getLocked())->toBe(Protection::PROTECTION_PROTECTED)
        ->and($sheet->getStyle('B15')->getProtection()->getLocked())->not->toBe(Protection::PROTECTION_UNPROTECTED)
        ->and($book->getSheet(1)->getCell('A2')->getValue())->toBe(Demo::CODE);
    $sheet->setCellValue('L15', 12);
    try {
        (new Xlsx($book))->setPreCalculateFormulas(false)->save($file);
        $result = app(PreviewInspectionWorkbook::class)->validateFile($file, $year, $week, [Demo::CODE => 1], Demo::LAST_ROW);
        expect($result['ready'])->toBeFalse()->and($result['errors'][0]['row'])->toBe(15);
    } finally {
        $book->disconnectWorksheets();
        unlink($file);
    }
});

test('sample workbooks prioritize customers with the fewest confirmed boxes', function () {
    $this->seed(PublicDemoOrganizationSeeder::class);
    $demo = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $options = InspectionCatalog::options($demo);
    $handCounts = Demo::handCounts($options);
    $customerIds = array_values(array_unique(array_map(fn (string $label): int => $options[$label]['customer_id'], array_keys($handCounts))));
    expect($customerIds)->toHaveCount(15);
    $clusterLabels = array_keys(array_filter($options, fn (array $option): bool => str_starts_with($option['hand_code'], 'CL')));
    expect($clusterLabels)->not->toBeEmpty()
        ->and($handCounts[$clusterLabels[0]])->toBe(12);

    $chosen = Demo::sampleProducts($demo, $options, $handCounts, 10);
    expect(array_unique(array_map(fn (string $label): int => $options[$label]['customer_id'], $chosen)))->toHaveCount(10);

    $customerWithHistory = $customerIds[0];
    $farm = $demo->operationalSites()->sole();
    $submission = DB::table('inspection_submissions')->insertGetId([
        'organization_id' => $demo->id, 'user_id' => User::factory()->create()->id,
        'filename' => 'prior-week-sample.xlsx', 'reporting_week' => '2026-W01', 'created_at' => now(),
    ]);
    DB::table('inspection_boxes')->insert([
        'organization_id' => $demo->id, 'submission_id' => $submission, 'farm_id' => $farm->id,
        'customer_id' => $customerWithHistory, 'farm_code' => '047', 'box_code' => '0404701014',
        'occurrences' => 0, 'score' => 100, 'sample' => '[]',
    ]);

    $file = tempnam(sys_get_temp_dir(), 'inspection-demo');
    $today = now('Asia/Manila');
    try {
        app(InspectionWorkbookTemplate::class)->write($demo, $file, (int) $today->format('o'), (int) $today->format('W'), Demo::sampleCodes($demo, (int) $today->format('o'), (int) $today->format('W')));
        $workbook = IOFactory::load($file);
        $labels = array_map(fn (int $row): string => $workbook->getSheet(0)->getCell("A{$row}")->getValue(), range(5, 14));
        $workbook->disconnectWorksheets();
        $sampledCustomers = array_map(fn (string $label): int => $options[$label]['customer_id'], $labels);
        expect(array_unique($sampledCustomers))->toHaveCount(10)
            ->and($sampledCustomers)->not->toContain($customerWithHistory);
    } finally {
        unlink($file);
    }
});

test('a Class A Cluster Pack product can generate a valid twelve-cluster inspection sample', function () {
    $this->seed(PublicDemoOrganizationSeeder::class);
    $demo = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $demo->productSpecifications()->where('pack_type', 'HP')->update(['enabled' => false]);
    $today = now('Asia/Manila');
    $year = (int) $today->format('o');
    $week = (int) $today->format('W');
    $file = tempnam(sys_get_temp_dir(), 'inspection-cluster-demo');

    try {
        app(InspectionWorkbookTemplate::class)->write($demo, $file, $year, $week, Demo::sampleCodes($demo, $year, $week));
        $book = IOFactory::load($file);
        $sheet = $book->getSheet(0);
        expect((string) $sheet->getCell('M5')->getCalculatedValue())->toStartWith('CL')
            ->and($sheet->getCell([17 + 11 * 15, 5])->getValue())->not->toBeNull();
        $book->disconnectWorksheets();

        $result = app(PreviewInspectionWorkbook::class)->handle($file, $demo, $year, $week);
        expect($result['ready'])->toBeTrue()
            ->and($result['samples'])->toBe(10)
            ->and($result['boxes'][0]['hand_code'])->toStartWith('CL')
            ->and($result['boxes'][0]['hands'])->toHaveCount(12);
    } finally {
        unlink($file);
    }
});

test('public enrollment rejects privileged roles and gives customers one stable demo account after verification', function () {
    $this->seed(PublicDemoOrganizationSeeder::class);
    $demo = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $foreign = Customer::factory()->create();
    $input = ['name' => 'Visitor', 'email' => 'visitor@example.test', 'password' => 'password', 'password_confirmation' => 'password'];
    $this->post(route('register.store'), $input + ['demo_role' => 'Organization Administrator'])->assertSessionHasErrors('demo_role');
    $this->post(route('register.store'), $input + ['demo_role' => 'Customer'])->assertSessionHasErrors('company_name');
    $this->post(route('register.store'), $input + ['demo_role' => 'Customer', 'company_name' => $foreign->name, 'customer_id' => $foreign->id])->assertSessionHasNoErrors();
    $user = User::whereEmail($input['email'])->sole();
    expect($user->company_name)->toBe($foreign->name)->and($user->organizations()->exists())->toBeFalse();
    $user->markEmailAsVerified();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();
    $membership = DB::table('customer_users')->where('user_id', $user->id)->sole();
    expect($membership->organization_id)->toBe($demo->id)->and($membership->customer_id)->not->toBe($foreign->id);
    $this->get(route('customers.portal.show', [$demo, $membership->customer_id]))->assertOk();
    $this->get(route('customers.portal.show', [$demo, $demo->customers()->where('id', '!=', $membership->customer_id)->firstOrFail()]))->assertNotFound();
    $this->get(route('inspection-upload.show', $demo))->assertForbidden();
    $this->assertDatabaseCount('customer_users', 1);
});

test('a public manager works only in the demo and cannot manage members', function () {
    $this->seed(PublicDemoOrganizationSeeder::class);
    $demo = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $foreign = Organization::factory()->create();
    $this->post(route('register.store'), ['name' => 'Demo Manager', 'email' => 'manager@example.test', 'password' => 'password', 'password_confirmation' => 'password', 'demo_role' => 'Manager', 'organization_id' => $foreign->id])->assertSessionHasNoErrors();
    $user = User::whereEmail('manager@example.test')->sole();
    $user->markEmailAsVerified();
    $this->actingAs($user)->get(route('inspection-upload.show', $demo))->assertOk();
    $this->get(route('access-reviews.index', $demo))->assertForbidden();
    $this->put(route('organizations.activate', $foreign))->assertNotFound();
    setPermissionsTeamId($demo->id);
    expect($user->getRoleNames()->all())->toBe(['Manager']);
});
