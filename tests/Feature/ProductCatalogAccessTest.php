<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('administrators control availability only inside the active organization', function () {
    $admin = User::factory()->create();
    $local = Organization::factory()->create();
    $foreign = Organization::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($local, $admin);
    $localItem = ProductSpecification::factory()->for($local)->create(['code' => '001']);
    $otherItem = ProductSpecification::factory()->for($foreign)->create(['code' => '001']);
    $this->actingAs($admin)->put(route('organizations.activate', $local))->assertRedirect();
    $this->get(route('product-catalog.index', $local))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('product-catalog')->has('items.data', 1)->where('items.data.0.id', $localItem->id));
    $url = route('product-catalog.update', [$local, $localItem]);
    $this->patch($url, ['enabled' => false])->assertRedirect();
    expect($localItem->fresh()->enabled)->toBeFalse()->and($otherItem->fresh()->enabled)->toBeTrue();
    $this->get(route('product-catalog.index', $foreign))->assertNotFound();
    $this->patch(route('product-catalog.update', [$local, $otherItem]), ['enabled' => false])->assertNotFound();
    $this->patch($url, ['enabled' => true])->assertRedirect();
    expect($localItem->fresh()->enabled)->toBeTrue();

    $member = User::factory()->create();
    $member->organizations()->attach($local);
    $this->actingAs($member)->put(route('organizations.activate', $local))->assertRedirect();
    $this->get(route('product-catalog.index', $local))->assertForbidden();
    $this->patch($url, ['enabled' => false])->assertForbidden();
});
