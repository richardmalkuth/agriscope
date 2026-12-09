<?php

namespace App\Http\Controllers;

use App\Models\OperationalSite;
use App\Models\OperationalSiteType;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OperationalSiteController extends Controller
{
    private function organization(Request $request, int $organizationId): Organization
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->getKey() === $organizationId, 404);
        Gate::authorize('manageOperationalSites', $organization);

        return $organization;
    }

    public function index(Request $request, int $organizationId): Response
    {
        $organization = $this->organization($request, $organizationId);

        return Inertia::render('operational-sites', [
            'organization' => $organization->only('id', 'name'),
            'sites' => $organization->operationalSites()->withTrashed()->with(['grower' => fn ($query) => $query->withTrashed()->select('id', 'name', 'code')])->with('type:id,name', 'farms:id,name', 'facilities:id,name')
                ->orderBy('name')->orderBy('id')->simplePaginate(25),
        ]);
    }

    public function create(Request $request, int $organizationId): Response
    {
        $organization = $this->organization($request, $organizationId);

        return Inertia::render('operational-site-create', [
            'organization' => $organization->only('id', 'name'),
            'growers' => $organization->growers()->orderBy('name')->get(['id', 'name', 'code']),
            'types' => OperationalSiteType::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function edit(Request $request, int $organizationId, int $operationalSiteId): Response
    {
        $organization = $this->organization($request, $organizationId);

        return Inertia::render('operational-site-edit', [
            'organization' => $organization->only('id', 'name'),
            'site' => $organization->operationalSites()->with('type:id,name', 'grower:id,name,code')->findOrFail($operationalSiteId),
            'growers' => $organization->growers()->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function growers(Request $request, int $organizationId): Response
    {
        $organization = $this->organization($request, $organizationId);

        return Inertia::render('growers', [
            'organization' => $organization->only('id', 'name'),
            'growers' => $organization->growers()->withTrashed()->orderBy('name')->orderBy('id')->simplePaginate(25, ['id', 'name', 'code', 'archived_at']),
        ]);
    }

    public function createGrower(Request $request, int $organizationId): Response
    {
        return Inertia::render('grower-form', [
            'organization' => $this->organization($request, $organizationId)->only('id', 'name'),
            'grower' => null,
        ]);
    }

    public function editGrower(Request $request, int $organizationId, int $growerId): Response
    {
        $organization = $this->organization($request, $organizationId);

        return Inertia::render('grower-form', [
            'organization' => $organization->only('id', 'name'),
            'grower' => $organization->growers()->findOrFail($growerId, ['id', 'name', 'code']),
        ]);
    }

    public function showGrower(Request $request, int $organizationId, int $growerId): Response
    {
        $organization = $this->organization($request, $organizationId);
        $grower = $organization->growers()->findOrFail($growerId);

        return Inertia::render('grower', [
            'organization' => $organization->only('id', 'name'),
            'grower' => $grower->only('id', 'name', 'code'),
            'sites' => $grower->sites()->with('type:id,name', 'farms:id,name', 'facilities:id,name')->orderBy('name')->orderBy('id')->simplePaginate(25),
        ]);
    }

    public function storeGrower(Request $request, int $organizationId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        DB::transaction(function () use ($request, $organization): void {
            Organization::lockForUpdate()->findOrFail($organization->id);
            $data = $request->validateWithBag('grower', [
                'name' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:64', Rule::unique('growers')->where('organization_id', $organization->id)],
                'organization_id' => ['prohibited'],
            ]);
            $grower = $organization->growers()->create($data);
            $this->audit($request, $organization, 'grower.created', ['grower_id' => $grower->id]);
        });

        return to_route('growers.index', $organizationId);
    }

    public function updateGrower(Request $request, int $organizationId, int $growerId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        DB::transaction(function () use ($request, $organization, $growerId): void {
            Organization::lockForUpdate()->findOrFail($organization->id);
            $grower = $organization->growers()->lockForUpdate()->findOrFail($growerId);
            $data = $request->validateWithBag('editGrower', [
                'name' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:64', Rule::unique('growers')->where('organization_id', $organization->id)->ignore($grower)],
                'organization_id' => ['prohibited'],
            ]);
            $grower->fill($data);
            if ($grower->isDirty()) {
                $grower->save();
                $this->audit($request, $organization, 'grower.updated', ['grower_id' => $grower->id]);
            }
        });

        return to_route('growers.index', $organizationId);
    }

    public function store(Request $request, int $organizationId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'grower_id' => ['nullable', 'integer'],
            'operational_site_type_id' => ['required', 'integer', 'exists:operational_site_types,id'],
            'organization_id' => ['prohibited'],
            'parent_operational_site_id' => ['prohibited'],
            'box_farm_code' => ['nullable', 'string', 'regex:/^[0-9]{3}$/D'],
        ]);
        $site = DB::transaction(function () use ($request, $organization, $data): OperationalSite {
            Organization::lockForUpdate()->findOrFail($organization->id);
            $facility = OperationalSiteType::whereKey($data['operational_site_type_id'])->soleValue('name') === 'Packing Facility';
            $growerId = $data['grower_id'] ?? null;
            if ((! $facility || $growerId !== null) && ! $organization->growers()->whereKey($growerId)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['grower_id' => 'Select a grower in this organization.']);
            }
            if ($organization->operationalSites()->withTrashed()->where('operational_site_type_id', $data['operational_site_type_id'])
                ->when(! $facility, fn ($query) => $query->where('grower_id', $growerId))->where('code', $data['code'])->exists()) {
                throw ValidationException::withMessages(['code' => 'This site code is already in use.']);
            }
            if ($facility && isset($data['box_farm_code'])) {
                throw ValidationException::withMessages(['box_farm_code' => 'Only farms have box codes.']);
            }
            if (! $facility) {
                $this->validateBoxCode($organization, $data['box_farm_code'] ?? $data['code']);
            }
            $site = $organization->operationalSites()->create($data);
            $this->audit($request, $organization, 'operational_site.created', ['operational_site_id' => $site->id, 'grower_id' => $growerId]);

            return $site;
        });

        return to_route('operational-sites.show', [$organization->id, $site->id]);
    }

    public function show(Request $request, int $organizationId, int $operationalSiteId): Response
    {
        $organization = $this->organization($request, $organizationId);
        $site = $organization->operationalSites()->with('type:id,name', 'grower:id,name,code')->findOrFail($operationalSiteId);
        $facility = $site->type->name === 'Packing Facility';

        return Inertia::render('operational-site', [
            'organization' => $organization->only('id', 'name'),
            'site' => $site,
            'subFarms' => $facility ? [] : $site->subFarms()->orderBy('name')->get(['id', 'name', 'code']),
            'assignments' => ($facility ? $site->farms()->with('grower:id,name,code') : $site->facilities())->orderBy('name')->get(['operational_sites.id', 'operational_sites.grower_id', 'code', 'name']),
            'availableFarms' => $facility ? $organization->operationalSites()->whereHas('grower')->whereRelation('type', 'name', 'Farm')->orderBy('name')->get(['id', 'name', 'code']) : [],
        ]);
    }

    public function update(Request $request, int $organizationId, int $operationalSiteId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $site = $organization->operationalSites()->findOrFail($operationalSiteId);

        DB::transaction(function () use ($request, $organization, $site): void {
            Organization::lockForUpdate()->findOrFail($organization->id);
            $site = $organization->operationalSites()->lockForUpdate()->findOrFail($site->id);
            $facility = $site->type->name === 'Packing Facility';
            $data = $request->validateWithBag('editSite', [
                'name' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:64', Rule::unique('operational_sites')
                    ->where('organization_id', $organization->id)->where('operational_site_type_id', $site->operational_site_type_id)
                    ->when(! $facility, fn ($rule) => $rule->where('grower_id', $site->grower_id))->ignore($site)],
                'organization_id' => ['prohibited'],
                'grower_id' => $facility ? ['sometimes', 'nullable', 'integer', Rule::exists('growers', 'id')->where('organization_id', $organization->id)->whereNull('archived_at')] : ['prohibited'],
                'operational_site_type_id' => ['prohibited'],
                'paired_farm_id' => ['prohibited'],
                'box_farm_code' => $facility ? ['prohibited'] : ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{3}$/D'],
            ]);
            $site->fill($data);
            if (! $facility) {
                $this->validateBoxCode($organization, $site->box_farm_code ?? $site->code, $site);
            }
            if ($site->isDirty('grower_id') && DB::table('customer_site_publications')->where('organization_id', $organization->id)->where('operational_site_id', $site->id)->exists()) {
                throw ValidationException::withMessages(['grower_id' => 'Unpublish this facility before changing its operator.'])->errorBag('editSite');
            }
            if ($site->isDirty()) {
                $site->save();
                $this->audit($request, $organization, 'operational_site.updated', ['operational_site_id' => $site->id]);
            }
        });

        return to_route('operational-sites.show', [$organizationId, $operationalSiteId]);
    }

    private function validateBoxCode(Organization $organization, string $code, ?OperationalSite $site = null): void
    {
        if (preg_match('/^[0-9]{3}$/D', $code) && $organization->operationalSites()->withTrashed()
            ->whereRelation('type', 'name', 'Farm')
            ->when($site, fn ($query) => $query->whereKeyNot($site->id))
            ->whereRaw('COALESCE(box_farm_code, code) = ?', [$code])->exists()) {
            throw ValidationException::withMessages(['box_farm_code' => 'Another farm in this organization already uses this box code.'])
                ->errorBag($site ? 'editSite' : 'default');
        }
    }

    public function saveAssignment(Request $request, int $organizationId, int $operationalSiteId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $data = $request->validate([
            'farm_id' => ['required', 'integer'],
            'packing_house_code' => ['required_with:production_ph_code', 'nullable', 'string', 'max:64'],
            'production_ph_code' => ['required_with:packing_house_code', 'nullable', 'string', 'max:64'],
        ]);
        DB::transaction(function () use ($organization, $operationalSiteId, $data, $request) {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $facility = $organization->operationalSites()->whereRelation('type', 'name', 'Packing Facility')->findOrFail($operationalSiteId);
            $farm = $organization->operationalSites()->whereHas('grower')->whereRelation('type', 'name', 'Farm')->find((int) $data['farm_id']);
            if (! $farm) {
                throw ValidationException::withMessages(['farm_id' => 'Select an active farm in this organization.']);
            }
            $codes = ['packing_house_code' => $data['packing_house_code'] ?? null, 'production_ph_code' => $data['production_ph_code'] ?? null];
            $assignments = DB::table('farm_facility_assignments')->where('organization_id', $organization->id);
            if ($codes['packing_house_code'] !== null && $assignments->where($codes)
                ->where(fn ($query) => $query->where('farm_id', '!=', $farm->id)->orWhere('facility_id', '!=', $facility->id))->exists()) {
                throw ValidationException::withMessages(['production_ph_code' => 'This O and Q pair already identifies another assignment.']);
            }
            $changes = $facility->farms()->syncWithoutDetaching([$farm->id => ['organization_id' => $organization->id, 'grower_id' => $farm->grower_id, ...$codes]]);
            if ($changes['attached'] || $changes['updated']) {
                $this->audit($request, $organization, 'facility.assignment_saved', ['facility_id' => $facility->id, 'farm_id' => $farm->id]);
            }
        });

        return to_route('operational-sites.show', [$organizationId, $operationalSiteId]);
    }

    public function removeAssignment(Request $request, int $organizationId, int $operationalSiteId, int $farmId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        DB::transaction(function () use ($organization, $operationalSiteId, $farmId, $request) {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $facility = $organization->operationalSites()->whereRelation('type', 'name', 'Packing Facility')->findOrFail($operationalSiteId);
            abort_unless($facility->farms()->detach($farmId) === 1, 404);
            $this->audit($request, $organization, 'facility.assignment_removed', ['facility_id' => $facility->id, 'farm_id' => $farmId]);
        });

        return to_route('operational-sites.show', [$organizationId, $operationalSiteId]);
    }

    /** @param array<string, int|null> $details */
    private function audit(Request $request, Organization $organization, string $action, array $details): void
    {
        DB::table('audit_events')->insert([
            'organization_id' => $organization->id, 'user_id' => $request->user()->id,
            'action' => $action, 'occurred_at' => now(), 'details' => json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }
}
