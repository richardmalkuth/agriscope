<?php

namespace Modules\Production\Http\Controllers;

use App\Actions\ReportingCalendar;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WeeklyProductionHistoryController
{
    public function __invoke(Request $request, int $organizationId): Response
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === $organizationId, 404);
        Gate::authorize('viewProductionHistory', $organization);
        $request->validate([
            'year' => ['nullable', 'integer', 'between:1,9999'],
            'week' => ['nullable', 'integer', 'between:1,53'],
            'period' => ['nullable', 'integer', 'between:1,13'],
            'quarter' => ['nullable', 'integer', 'between:1,4'],
            'farm_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $year = $request->integer('year') ?: (int) now()->format('o');
        $calendar = new ReportingCalendar($year);
        $week = $request->integer('week') ?: null;
        $period = $request->integer('period') ?: null;
        $quarter = $request->integer('quarter') ?: null;
        if ($week !== null && $week > $calendar->weekCount) {
            throw ValidationException::withMessages(['week' => "ISO year {$year} has {$calendar->weekCount} weeks."]);
        }
        $farms = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')->orderBy('name')->orderBy('id')->get(['id', 'name', 'code']);
        $farmId = $request->integer('farm_id') ?: null;
        if ($farmId !== null && ! $farms->contains('id', $farmId)) {
            throw ValidationException::withMessages(['farm_id' => 'Select a farm in the active organization.']);
        }

        $query = DB::table('weekly_production_records as r')
            ->join('operational_sites as f', 'f.id', '=', 'r.farm_id')
            ->join('product_specifications as s', 's.id', '=', 'r.product_specification_id')
            ->join('commodities as c', 'c.id', '=', 'r.commodity_id')
            ->where('r.organization_id', $organizationId)->where('r.iso_year', $year)->where('c.code', 'banana');
        if ($farmId !== null) {
            $query->where('r.farm_id', $farmId);
        }
        if ($week !== null) {
            $query->where('r.iso_week', $week);
        }
        if ($period !== null) {
            $query->whereIn('r.iso_week', $calendar->weeksInPeriod($period));
        }
        if ($quarter !== null) {
            $quarterRange = $calendar->quarter($quarter);
            $query->whereBetween('r.iso_week', [(int) $quarterRange->start->format('W'), (int) $quarterRange->lastDay()->format('W')]);
        }

        $total = (clone $query)->selectRaw('cast(sum(r.produced_boxes) as text) as boxes')->value('boxes');
        $rows = $query->select('r.id', 'r.iso_week', 'r.grade', 'f.name as farm', 'f.code as farm_code',
            's.code as item', 's.description as specification')
            ->selectRaw('cast(r.produced_boxes as text) as produced_boxes, cast(sum(r.produced_boxes) over (partition by r.farm_id, r.iso_week) as text) as farm_week_boxes')
            ->orderByDesc('r.iso_week')->orderBy('f.name')->orderBy('f.id')->orderBy('s.code')->orderBy('r.grade')
            ->simplePaginate(25)->withQueryString();

        return Inertia::render('weekly-production-history', [
            'canEnter' => Gate::allows('enterWeeklyProduction', $organization),
            'organization' => $organization->only('id', 'name'), 'farms' => $farms, 'rows' => $rows, 'totalBoxes' => $total,
            'filters' => ['year' => $year, 'week' => $week, 'period' => $period, 'quarter' => $quarter, 'farm_id' => $farmId],
        ]);
    }
}
