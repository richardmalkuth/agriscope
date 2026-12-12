<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('administrators can only read the catalog of the active organization', function () {
    $admin = User::factory()->create();
    $local = Organization::factory()->create();
    $foreign = Organization::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($local, $admin);
    $localItem = ProductSpecification::factory()->for($local)->create(['brand' => 'Test Brand']);
    $otherItem = ProductSpecification::factory()->for($foreign)->create(['brand' => 'Test Brand']);
    $this->actingAs($admin)->put(route('organizations.activate', $local))->assertRedirect();
    $this->get(route('product-catalog.index', $local))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('product-catalog')->has('items.data', 1)->where('items.data.0.id', $localItem->id));
    $this->patch(route('product-catalog.index', $local).'/'.$localItem->id, ['enabled' => false])->assertNotFound();
    $this->get(route('product-catalog.index', $foreign))->assertNotFound();
    $member = User::factory()->create();
    $member->organizations()->attach($local);
    $this->actingAs($member)->put(route('organizations.activate', $local))->assertRedirect();
    $this->get(route('product-catalog.index', $local))->assertForbidden();
});
