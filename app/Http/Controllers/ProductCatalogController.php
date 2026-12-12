<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProductCatalogController extends Controller
{
    private function organization(Request $request, int $organizationId): Organization
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === $organizationId, 404);
        Gate::authorize('manageProductCatalog', $organization);

        return $organization;
    }

    public function index(Request $request, int $organizationId): Response
    {
        $organization = $this->organization($request, $organizationId);

        return Inertia::render('product-catalog', [
            'organization' => $organization->only('id', 'name'),
            'items' => $organization->productSpecifications()->orderBy('brand')->orderBy('pack_type')->orderBy('packs_per_box')->orderBy('id')->simplePaginate(25, ['id', 'brand', 'nominal_box_weight_kg', 'grade', 'pack_type', 'packs_per_box', 'enabled']),
        ]);
    }
}
