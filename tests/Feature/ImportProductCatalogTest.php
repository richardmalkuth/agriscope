<?php

use App\Models\Organization;
use App\Models\ProductSpecification;

beforeEach(function () {
    $this->file = tempnam(sys_get_temp_dir(), 'fictional-catalog-');
    file_put_contents($this->file, "Item No,Source descriptions,Pack type,Packs per box,Review note,Grade\n0002,Demo hands,HP,5,,\n2,Demo clusters,CP,null,,B\n");
});

afterEach(function () {
    unlink($this->file);
});

test('validates privately then updates only the requested organization on apply', function () {
    $organization = Organization::factory()->create();
    $other = ProductSpecification::factory()->create(['code' => '0002']);
    $this->artisan('catalog:import', ['file' => $this->file])->assertSuccessful();
    $this->artisan('catalog:import', ['file' => $this->file, '--apply' => true])->assertFailed();
    expect($organization->productSpecifications()->count())->toBe(0);

    $options = ['file' => $this->file, '--apply' => true, '--organization' => (string) $organization->id];
    $this->artisan('catalog:import', $options)->assertSuccessful();
    $organization->productSpecifications()->where('code', '0002')->update(['enabled' => false]);
    $this->artisan('catalog:import', $options)->assertSuccessful();
    $items = $organization->productSpecifications()->get()->keyBy('code');
    expect($items)->toHaveCount(2)
        ->and($items['0002']->enabled)->toBeFalse()
        ->and($items['0002']->only('pack_type', 'packs_per_box', 'grade'))->toBe(['pack_type' => 'HP', 'packs_per_box' => 5, 'grade' => 'A'])
        ->and($items['2']->only('pack_type', 'packs_per_box', 'grade'))->toBe(['pack_type' => 'CP', 'packs_per_box' => null, 'grade' => 'B'])
        ->and($other->fresh()->description)->toBe($other->description);
});

test('rejects the entire catalog when a row needs correction', function (string $row) {
    $organization = Organization::factory()->create();
    file_put_contents($this->file, $row."\n", FILE_APPEND);
    $this->artisan('catalog:import', ['file' => $this->file, '--apply' => true, '--organization' => (string) $organization->id])->assertFailed();
    expect($organization->productSpecifications()->count())->toBe(0);
})->with(['0002,Repeated,CP,1,,A', '3,Demo,HP,0,,A', '3,Demo,XX,4,,A', '3,Demo,HP,4,remove,B', '3,Demo,HP,4,,C']);
