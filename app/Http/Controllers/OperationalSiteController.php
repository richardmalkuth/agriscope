<?php

namespace App\Http\Controllers;

use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\OperationalSiteType;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
            'growers' => $organization->growers()->orderBy('name')->get(['id', 'name', 'code']),
            'availableFarms' => $this->availableFarms($organization),
            'types' => OperationalSiteType::orderBy('name')->get(['id', 'name']),
            'sites' => $organization->operationalSites()->with('type:id,name', 'grower:id,name,code')
                ->orderBy('name')->orderBy('id')->simplePaginate(25),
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

        return to_route('operational-sites.index', $organizationId);
    }

    public function store(Request $request, int $organizationId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grower_id' => ['required', 'integer'],
            'operational_site_type_id' => ['required', 'integer', 'exists:operational_site_types,id'],
            'organization_id' => ['prohibited'],
            'parent_operational_site_id' => ['prohibited'],
        ]);
        $type = OperationalSiteType::findOrFail((int) $data['operational_site_type_id']);
        $isFacility = $type->name === 'Packing Facility';
        $pair = $request->validate([
            'code' => $isFacility ? ['prohibited'] : ['required', 'string', 'max:64'],
            'paired_farm_id' => $isFacility ? ['required', 'integer'] : ['prohibited'],
        ]);

        $site = DB::transaction(function () use ($request, $organization, $data, $pair, $isFacility): OperationalSite {
            $grower = $organization->growers()->whereKey($data['grower_id'])->lockForUpdate()->first();
            if (! $grower) {
                throw ValidationException::withMessages(['grower_id' => 'Select a grower in this organization.']);
            }

            $farm = $isFacility ? $this->eligibleFarm($grower, (int) $pair['paired_farm_id']) : null;
            $code = $farm !== null ? $farm->code : $pair['code'];
            if (! $farm && $grower->sites()->where('operational_site_type_id', $data['operational_site_type_id'])->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['code' => 'This grower already has a farm with this code.']);
            }

            $site = $organization->operationalSites()->create([
                ...$data, 'code' => $code, 'paired_farm_id' => $farm?->id,
            ]);
            $this->audit($request, $organization, 'operational_site.created', [
                'operational_site_id' => $site->id, 'grower_id' => $grower->id, 'paired_farm_id' => $farm?->id,
            ]);

            return $site;
        });

        return to_route('operational-sites.show', [$organization->id, $site->id]);
    }

    public function show(Request $request, int $organizationId, int $operationalSiteId): Response
    {
        $organization = $this->organization($request, $organizationId);
        $site = $organization->operationalSites()->with('type:id,name', 'grower:id,name,code')->findOrFail($operationalSiteId);
        $paired = $organization->operationalSites()->where('grower_id', $site->grower_id);
        $facility = $site->type->name === 'Packing Facility';

        return Inertia::render('operational-site', [
            'organization' => $organization->only('id', 'name'),
            'site' => $site,
            'pairedSite' => $facility ? $paired->find($site->paired_farm_id, ['id', 'name', 'code'])
                : $paired->where('paired_farm_id', $site->id)->first(['id', 'name', 'code']),
            'availableFarms' => $facility ? $this->availableFarms($organization, $site->grower_id) : [],
        ]);
    }

    public function updatePair(Request $request, int $organizationId, int $operationalSiteId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $site = $organization->operationalSites()->findOrFail($operationalSiteId);
        abort_unless($site->type->name === 'Packing Facility', 422);
        $data = $request->validate(['paired_farm_id' => ['required', 'integer']]);

        DB::transaction(function () use ($organization, $site, $data, $request): void {
            $grower = $organization->growers()->lockForUpdate()->findOrFail($site->grower_id);
            $site->refresh();
            if ($site->paired_farm_id === (int) $data['paired_farm_id']) {
                return;
            }
            $farm = $this->eligibleFarm($grower, (int) $data['paired_farm_id']);
            $previous = $site->paired_farm_id;
            $site->update(['paired_farm_id' => $farm->id, 'code' => $farm->code]);
            $this->audit($request, $organization, 'operational_site.pair_updated', [
                'operational_site_id' => $site->id, 'previous_farm_id' => $previous, 'paired_farm_id' => $farm->id,
            ]);
        });

        return to_route('operational-sites.show', [$organizationId, $operationalSiteId]);
    }

    private function eligibleFarm(Grower $grower, int $farmId): OperationalSite
    {
        $farm = $grower->sites()->whereRelation('type', 'name', 'Farm')->find($farmId);
        if (! $farm || $grower->sites()->where('paired_farm_id', $farmId)->exists()) {
            throw ValidationException::withMessages(['paired_farm_id' => 'Select an unpaired farm belonging to this grower.']);
        }

        return $farm;
    }

    /** @return Collection<int, OperationalSite> */
    private function availableFarms(Organization $organization, ?int $growerId = null): Collection
    {
        $query = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')
            ->whereNotIn('id', $organization->operationalSites()->whereNotNull('paired_farm_id')->select('paired_farm_id')->getQuery());
        if ($growerId !== null) {
            $query->where('grower_id', $growerId);
        }

        return $query->orderBy('name')->orderBy('id')->get(['id', 'grower_id', 'name', 'code']);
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
