<?php

use App\Models\Organization;
use App\Models\ProductSpecification;

beforeEach(function () {
    $this->file = tempnam(sys_get_temp_dir(), 'fictional-catalog-');
    file_put_contents($this->file, "brand,pack_type,packs_per_box,consignee,market\nCanopy,HP,5,Demo Buyer,North\nMeadow,CP,8,Demo Buyer,South\n");
});

afterEach(function () {
    unlink($this->file);
});

test('validates privately then updates only the requested organization on apply', function () {
    $organization = Organization::factory()->create();
    $other = ProductSpecification::factory()->create(['brand' => 'Canopy']);
    $this->artisan('catalog:import', ['file' => $this->file])->assertSuccessful();
    $this->artisan('catalog:import', ['file' => $this->file, '--apply' => true])->assertFailed();
    expect($organization->productSpecifications()->count())->toBe(0);

    $options = ['file' => $this->file, '--apply' => true, '--organization' => (string) $organization->id];
    $this->artisan('catalog:import', $options)->assertSuccessful();
    $organization->productSpecifications()->where('brand', 'Canopy')->update(['enabled' => false]);
    $this->artisan('catalog:import', $options)->assertSuccessful();
    $items = $organization->productSpecifications()->get()->keyBy('brand');
    expect($items)->toHaveCount(2)
        ->and($items['Canopy']->enabled)->toBeFalse()
        ->and($items['Canopy']->only('pack_type', 'packs_per_box', 'grade'))->toBe(['pack_type' => 'HP', 'packs_per_box' => 5, 'grade' => 'A'])
        ->and($items['Meadow']->only('pack_type', 'packs_per_box', 'grade'))->toBe(['pack_type' => 'CP', 'packs_per_box' => 8, 'grade' => 'A'])
        ->and($other->fresh()->brand)->toBe($other->brand);
});

test('rejects the entire catalog when a row needs correction', function (string $row) {
    $organization = Organization::factory()->create();
    file_put_contents($this->file, $row."\n", FILE_APPEND);
    $this->artisan('catalog:import', ['file' => $this->file, '--apply' => true, '--organization' => (string) $organization->id])->assertFailed();
    expect($organization->productSpecifications()->count())->toBe(0);
})->with([',HP,5,Demo Buyer,North', 'Demo,CP,0,Demo Buyer,North', 'Demo,XX,4,Demo Buyer,North', 'Demo,CP,4,,North', 'Demo,CP,4,Demo Buyer,']);
