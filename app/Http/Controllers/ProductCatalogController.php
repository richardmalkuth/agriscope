<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'items' => $organization->productSpecifications()->orderBy('code')->simplePaginate(25, ['id', 'code', 'description', 'grade', 'pack_type', 'packs_per_box', 'enabled']),
        ]);
    }

    public function update(Request $request, int $organizationId, int $itemId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $request->validate(['enabled' => ['required', 'boolean'], 'organization_id' => ['prohibited']]);
        DB::transaction(function () use ($organization, $itemId, $request) {
            $item = $organization->productSpecifications()->lockForUpdate()->findOrFail($itemId);
            $item->enabled = $request->boolean('enabled');
            if ($item->isDirty('enabled')) {
                $item->save();
                DB::table('audit_events')->insert([
                    'organization_id' => $organization->id, 'user_id' => $request->user()->id,
                    'action' => 'product_specification.availability_updated', 'occurred_at' => now(),
                    'details' => json_encode(['product_specification_id' => $item->id, 'enabled' => $item->enabled], JSON_THROW_ON_ERROR),
                ]);
            }
        });

        return back();
    }
}
