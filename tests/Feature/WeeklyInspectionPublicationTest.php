<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Customer;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->travelTo(new DateTimeImmutable('2026-12-14 00:00 Asia/Manila'));
    $this->organization = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    app(ConfigureOrganizationRoles::class)->handle($this->organization);
    setPermissionsTeamId($this->organization->id);
    $this->manager = User::factory()->create();
    $this->manager->organizations()->attach($this->organization);
    $this->manager->assignRole('Manager');
    setPermissionsTeamId(null);
    $this->farm = OperationalSite::factory()->for($this->organization)->create(['code' => '030', 'box_farm_code' => '030']);
    $this->buyerA = Customer::factory()->for($this->organization)->create();
    $this->buyerB = Customer::factory()->for($this->organization)->create();
    $this->buyerC = Customer::factory()->for($this->organization)->create();
    $this->week = '2026-W50';
});

function publicationSample(OperationalSite $farm, Customer $buyer, string $week, string $code, int $score, string $defect): void
{
    $submission = DB::table('inspection_submissions')->insertGetId([
        'organization_id' => $farm->organization_id, 'user_id' => User::factory()->create()->id,
        'reporting_week' => $week, 'filename' => 'fictional-samples.xlsx', 'created_at' => now(),
    ]);
    $box = DB::table('inspection_boxes')->insertGetId([
        'organization_id' => $farm->organization_id, 'farm_id' => $farm->id, 'submission_id' => $submission,
        'customer_id' => $buyer->id, 'farm_code' => $farm->box_farm_code,
        'box_code' => $code, 'score' => $score, 'occurrences' => 1, 'sample' => '{}',
    ]);
    DB::table('inspection_box_defects')->insert(['box_id' => $box, 'code' => $defect, 'occurrences' => 1]);
}

function publicationCustomerUser(Customer $customer, string $role = Customer::ROLE, array $siteIds = []): User
{
    $user = User::factory()->create();
    $user->organizations()->attach($customer->organization_id, ['portal_only' => true]);
    setPermissionsTeamId($customer->organization_id);
    $user->assignRole($role);
    setPermissionsTeamId(null);
    DB::table('customer_users')->insert([
        'customer_id' => $customer->id, 'organization_id' => $customer->organization_id,
        'user_id' => $user->id, 'role' => $role, 'site_ids' => json_encode($siteIds, JSON_THROW_ON_ERROR),
    ]);

    return $user;
}

test('one farm publication shows live consignee totals and defects to each customer without grower assignments', function () {
    $customerA = publicationCustomerUser($this->buyerA);
    $customerB = publicationCustomerUser($this->buyerB);
    $customerC = publicationCustomerUser($this->buyerC);
    foreach (range(1, 10) as $number) {
        $isA = $number <= 6;
        publicationSample($this->farm, $isA ? $this->buyerA : $this->buyerB, $this->week,
            '0403012071'.dechex($number), $isA ? 90 : 60, $isA ? 'NB' : 'UW');
    }
    $portal = fn (Customer $customer) => route('customer-inspection-summaries.index', [$this->organization, $customer]);
    $this->actingAs($customerA)->put(route('organizations.activate', $this->organization));
    $this->get($portal($this->buyerA))->assertInertia(fn (Page $page) => $page->has('summaries.data', 0));

    $index = route('inspection-publications.index', $this->organization);
    $publish = route('inspection-publications.store', $this->organization);
    $this->actingAs($this->manager)->get($index)->assertInertia(fn (Page $page) => $page
        ->where('week', $this->week)->where('farms.0.boxes', 10)->where('farms.0.score', 78)->where('farms.0.published', false));
    $data = ['week' => $this->week, 'farm_ids' => [$this->farm->id]];
    $this->post($publish, $data)->assertRedirect();
    $this->post($publish, $data)->assertRedirect();
    $this->assertDatabaseCount('inspection_weekly_publications', 1);
    expect(DB::table('audit_events')->where('action', 'inspection_week.published')->count())->toBe(1);
    $this->get($index)->assertInertia(fn (Page $page) => $page->where('farms.0.published', true));

    $this->actingAs($customerA)->get($portal($this->buyerA))->assertInertia(fn (Page $page) => $page
        ->has('summaries.data', 1)->where('summaries.data.0.code', '030')->where('summaries.data.0.start', '2026-12-07')
        ->where('summaries.data.0.boxes', 6)->where('summaries.data.0.score', 90)
        ->where('summaries.data.0.defects', [['code' => 'NB', 'name' => 'New Bruise', 'total' => 6]])
        ->missing('summaries.data.0.sample')->missing('summaries.data.0.box_code'));
    $this->get($portal($this->buyerB))->assertNotFound();
    $foreignCustomer = Customer::factory()->create();
    $this->get(route('customer-inspection-summaries.index', [$foreignCustomer->organization_id, $foreignCustomer]))->assertNotFound();
    $this->get(route('customer-inspection-summaries.index', [$this->organization, $foreignCustomer]))->assertNotFound();
    $this->actingAs($customerB)->get($portal($this->buyerB))->assertInertia(fn (Page $page) => $page
        ->has('summaries.data', 1)->where('summaries.data.0.boxes', 4)->where('summaries.data.0.score', 60)
        ->where('summaries.data.0.defects', [['code' => 'UW', 'name' => 'Underweight', 'total' => 4]]));
    $this->actingAs($customerC)->get($portal($this->buyerC))->assertInertia(fn (Page $page) => $page->has('summaries.data', 0));

    publicationSample($this->farm, $this->buyerA, $this->week, '0403012071Z', 20, 'NB');
    $lateBox = DB::table('inspection_boxes')->where('box_code', '0403012071Z')->soleValue('id');
    foreach (['NS', 'PB', 'PS', 'NI', 'MF'] as $defect) {
        DB::table('inspection_box_defects')->insert(['box_id' => $lateBox, 'code' => $defect, 'occurrences' => 1]);
    }
    $this->actingAs($customerA)->get($portal($this->buyerA))->assertInertia(fn (Page $page) => $page
        ->where('summaries.data.0.boxes', 7)->where('summaries.data.0.score', 80)
        ->has('summaries.data.0.defects', 5)->where('summaries.data.0.defects.0.total', 7));
});

test('bulk publication rejects current weeks, empty farms, unauthorized staff and other tenants atomically', function () {
    $second = OperationalSite::factory()->for($this->organization)->create(['code' => '031', 'box_farm_code' => '031']);
    $empty = OperationalSite::factory()->for($this->organization)->create(['code' => '032', 'box_farm_code' => '032']);
    $foreign = OperationalSite::factory()->create();
    publicationSample($this->farm, $this->buyerA, $this->week, '0403012071', 90, 'NB');
    publicationSample($second, $this->buyerB, $this->week, '0403112071', 90, 'NB');
    publicationSample($this->farm, $this->buyerA, '2026-W51', '0403012141', 90, 'NB');
    $url = route('inspection-publications.store', $this->organization);
    $payload = ['week' => $this->week, 'farm_ids' => [$this->farm->id, $second->id]];
    $this->actingAs($this->manager)->put(route('organizations.activate', $this->organization));
    $this->post($url, ['week' => '2026-W51', 'farm_ids' => [$this->farm->id]])->assertSessionHasErrors('week');
    foreach ([$empty, $foreign] as $invalid) {
        $this->post($url, array_replace($payload, ['farm_ids' => [$this->farm->id, $invalid->id]]))->assertSessionHasErrors('farm_ids');
        $this->assertDatabaseCount('inspection_weekly_publications', 0);
    }
    $this->post(route('inspection-publications.store', $foreign->organization_id), $payload)->assertNotFound();
    $encoder = User::factory()->create();
    $encoder->organizations()->attach($this->organization);
    setPermissionsTeamId($this->organization->id);
    $encoder->assignRole('Encoder');
    $this->actingAs($encoder)->post($url, $payload)->assertForbidden();
    $this->actingAs($this->manager)->post($url, $payload)->assertRedirect();
    $this->assertDatabaseCount('inspection_weekly_publications', 2);
});

test('demo managers wait through the late week and scheduled publication keeps late boxes customer scoped', function () {
    $this->organization->forceFill(['demo_key' => Organization::PUBLIC_DEMO])->save();
    publicationSample($this->farm, $this->buyerA, $this->week, '04030120711', 90, 'NB');
    $visitor = publicationCustomerUser($this->buyerA);
    $portal = route('customer-inspection-summaries.index', [$this->organization, $this->buyerA]);
    $this->actingAs($this->manager)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->post(route('inspection-publications.store', $this->organization), [
        'week' => $this->week, 'farm_ids' => [$this->farm->id],
    ])->assertSessionHasErrors('week');
    $this->travelTo(new DateTimeImmutable('2026-12-20 23:59 Asia/Manila'));
    publicationSample($this->farm, $this->buyerA, $this->week, '04030120712', 70, 'NB');
    publicationSample($this->farm, $this->buyerB, $this->week, '04030120713', 20, 'UW');
    $this->actingAs($visitor)->put(route('organizations.activate', $this->organization))->assertRedirect();
    $this->get($portal)->assertInertia(fn (Page $page) => $page->has('summaries.data', 0));
    $this->travelTo(new DateTimeImmutable('2026-12-21 00:15 Asia/Manila'));
    $this->artisan('demo:activity close')->assertSuccessful();
    $this->artisan('demo:activity close')->assertSuccessful();
    $this->assertDatabaseCount('inspection_weekly_publications', 1);
    $this->get($portal)->assertInertia(fn (Page $page) => $page->has('summaries.data', 1)
        ->where('summaries.data.0.boxes', 2)->where('summaries.data.0.score', 80)
        ->where('summaries.data.0.defects', [['code' => 'NB', 'name' => 'New Bruise', 'total' => 2]]));
});
