<?php

use App\Actions\PreviewProductionLines;
use App\Models\OperationalSite;
use App\Models\OperationalSiteType;
use App\Models\Organization;
use App\Models\ProductSpecification;

function previewFacilityPair(Organization $organization, string $packingCode, string $productionCode): array
{
    $farm = OperationalSite::factory()->for($organization)->create();
    $facility = OperationalSite::factory()->for($organization)->create([
        'grower_id' => $farm->grower_id, 'code' => $farm->code,
        'operational_site_type_id' => OperationalSiteType::whereName('Packing Facility')->sole()->id,
    ]);
    $facility->farms()->attach($farm->id, [
        'organization_id' => $organization->id, 'grower_id' => $farm->grower_id,
        'packing_house_code' => $packingCode, 'production_ph_code' => $productionCode,
    ]);

    return ['facility' => $facility->only('id', 'code', 'name'), 'farm' => $farm->only('id', 'code', 'name')];
}

beforeEach(function () {
    $this->organization = Organization::factory()->create();
    $this->source = previewFacilityPair($this->organization, '01', '003');
    foreach (['0002', '2'] as $code) {
        $item = ProductSpecification::factory()->for($this->organization)->create(['brand' => $code, 'pack_type' => $code === '0002' ? 'HP' : 'CP', 'packs_per_box' => $code === '0002' ? 5 : 8]);
        $this->items[$code] = $item->only('id', 'brand', 'grade', 'pack_type', 'packs_per_box');
    }
    $this->line = ['posting_date' => '2027-01-03', 'product_specification_id' => (string) $this->items['0002']['id'], 'packing_house_code' => '01',
        'production_ph_code' => '003', 'document_number' => '0014'];
});

test('groups only matching business fields while ignoring row counters and field order', function () {
    $lines = [
        2 => $this->line + ['#' => '1', 'quantity' => '060'],
        3 => array_reverse($this->line) + ['#' => '2', 'quantity' => '40'],
        4 => array_replace($this->line, ['document_number' => '0015', 'quantity' => '0']),
        5 => array_replace($this->line, ['product_specification_id' => (string) $this->items['2']['id'], 'quantity' => '']),
    ];
    $preview = (new PreviewProductionLines)->handle($this->organization, $lines, 2026, 53, $this->source['farm']['id']);
    expect($preview['groups'])->toBe([
        ['rows' => [2, 3], 'produced_boxes' => 100, 'specification' => $this->items['0002']] + $this->source,
        ['rows' => [4], 'produced_boxes' => 0, 'specification' => $this->items['0002']] + $this->source,
        ['rows' => [5], 'produced_boxes' => null, 'specification' => $this->items['2']] + $this->source,
    ])->and($preview['errors'])->toBe([])->and($preview['duplicates'])->toBe([])->and($preview['can_confirm'])->toBeTrue();
});

test('holds groups containing identical lines for uploader review', function () {
    $lines = [2 => $this->line + ['quantity' => '60'], 3 => $this->line + ['quantity' => '40'],
        4 => $this->line + ['quantity' => '060', '#' => '3']];
    $preview = (new PreviewProductionLines)->handle($this->organization, $lines, 2026, 53, $this->source['farm']['id']);
    expect($preview['duplicates'])->toBe([[2, 4]])->and($preview['can_confirm'])->toBeFalse()->and($preview['groups'])->toBe([]);
});

test('reports invalid rows before totaling and uses the posting date across the ISO year boundary', function () {
    $lines = [2 => ['posting_date' => '2027-01-04', 'quantity' => '-1', 'remarks' => 'WK 53 2026'],
        3 => array_replace($this->line, ['posting_date' => '2026-12-32', 'quantity' => '2.5']),
        4 => $this->line + ['quantity' => '8']];
    $preview = (new PreviewProductionLines)->handle($this->organization, $lines, 2026, 53, $this->source['farm']['id']);
    expect($preview['errors'][2])->toHaveKeys(['posting_date', 'quantity', 'product_specification_id', 'packing_house_code', 'production_ph_code'])
        ->and($preview['errors'][2]['posting_date'])->toContain('2026-12-28 through 2027-01-03')
        ->and($preview['errors'][3])->toHaveKeys(['posting_date', 'quantity'])
        ->and($preview['groups'])->toBe([['rows' => [4], 'produced_boxes' => 8, 'specification' => $this->items['0002']] + $this->source]);
});

test('lookup excludes foreign-only codes and resolves shared codes in the selected catalog', function () {
    $other = Organization::factory()->create();
    ProductSpecification::factory()->for($other)->create(['brand' => '0002', 'grade' => 'Foreign grade']);
    $foreignItem = ProductSpecification::factory()->for($other)->create(['brand' => 'OTHER']);
    $lines = [2 => $this->line + ['quantity' => '60'], 3 => array_replace($this->line, ['product_specification_id' => (string) $foreignItem->id, 'quantity' => '75'])];
    $preview = (new PreviewProductionLines)->handle($this->organization, $lines, 2026, 53, $this->source['farm']['id']);

    expect($preview['groups'])->toBe([['rows' => [2], 'produced_boxes' => 60, 'specification' => $this->items['0002']] + $this->source])
        ->and($preview['errors'][3])->toHaveKey('product_specification_id');
});

test('a disabled local item blocks preview even if another organization enables the code', function () {
    $this->organization->productSpecifications()->where('brand', '0002')->update(['enabled' => false]);
    ProductSpecification::factory()->create(['brand' => '0002']);
    $preview = (new PreviewProductionLines)->handle($this->organization, [2 => $this->line], 2026, 53, $this->source['farm']['id']);
    expect($preview['groups'])->toBe([])->and($preview['errors'][2]['product_specification_id'])->toContain('disabled');
});

test('validates both facility codes inside the organization and blocks a partly valid upload', function () {
    $other = Organization::factory()->create();
    previewFacilityPair($other, '01', '003');
    previewFacilityPair($other, '01', '009');
    previewFacilityPair($this->organization, '02', '009');
    $lines = [
        2 => $this->line,
        3 => array_replace($this->line, ['production_ph_code' => '009']),
        4 => array_replace($this->line, ['production_ph_code' => '3']),
        5 => array_replace($this->line, ['packing_house_code' => '02', 'production_ph_code' => '009']),
        6 => array_replace($this->line, ['production_ph_code' => '']),
    ];
    $preview = (new PreviewProductionLines)->handle($this->organization, $lines, 2026, 53, $this->source['farm']['id']);
    expect($preview['groups'])->toHaveCount(1)
        ->and($preview['groups'][0]['facility'])->toBe($this->source['facility'])
        ->and($preview['errors'][3]['packing_house_code'])->toContain('Unknown')
        ->and($preview['errors'][4]['production_ph_code'])->toContain('Unknown')
        ->and($preview['errors'][5]['production_ph_code'])->toContain('different farm')
        ->and($preview['errors'][6]['production_ph_code'])->toContain('Enter both')
        ->and($preview['can_confirm'])->toBeFalse();
});

test('flags ambiguous facility pairs even when one match belongs to the selected farm', function () {
    previewFacilityPair($this->organization, '01', '003');
    $preview = (new PreviewProductionLines)->handle($this->organization, [2 => $this->line], 2026, 53, $this->source['farm']['id']);
    expect($preview['errors'][2]['production_ph_code'])->toContain('multiple farm–facility assignments')
        ->and($preview['groups'])->toBe([])->and($preview['can_confirm'])->toBeFalse();
});

test('different production PH codes select distinct farms at a shared packing facility', function () {
    $facility = $this->organization->operationalSites()->findOrFail($this->source['facility']['id']);
    $second = OperationalSite::factory()->for($this->organization)->for($facility->grower)->create();
    $facility->farms()->attach($second, ['organization_id' => $this->organization->id, 'grower_id' => $second->grower_id,
        'packing_house_code' => '01', 'production_ph_code' => '005']);
    $lines = [2 => array_replace($this->line, ['production_ph_code' => '005', 'quantity' => '12'])];
    $preview = (new PreviewProductionLines)->handle($this->organization, $lines, 2026, 53, $second->id);
    expect($preview['can_confirm'])->toBeTrue()
        ->and($preview['groups'][0]['farm']['id'])->toBe($second->id)
        ->and($preview['groups'][0]['facility']['id'])->toBe($facility->id);
});
