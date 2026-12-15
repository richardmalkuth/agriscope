<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InspectionReport
{
    /** @return array<string,mixed> */
    public function data(Organization $organization, Request $request, bool $details = false): array
    {
        $filters = $request->validate(['week' => ['sometimes', 'string', 'regex:/^(all|[0-9]{4}-W(0[1-9]|[1-4][0-9]|5[0-3]))$/D'], 'farm' => ['sometimes', 'string', 'regex:/^(all|[0-9]{3})$/D']]);
        $current = now(InspectionUploadWindow::TIMEZONE)->format('o-\WW');
        $week = $filters['week'] ?? $current;
        $farm = $filters['farm'] ?? 'all';
        $submissions = DB::table('inspection_submissions')->where('organization_id', $organization->id);
        $base = DB::table('inspection_boxes as b')->join('inspection_submissions as s', 's.id', '=', 'b.submission_id')
            ->where('s.organization_id', $organization->id)->where('b.organization_id', $organization->id);
        $farms = (clone $base)->join('operational_sites as f', 'f.id', '=', 'b.farm_id')
            ->where('f.organization_id', $organization->id)->groupBy('b.farm_code')->orderBy('b.farm_code')
            ->select('b.farm_code as code')->selectRaw('min(f.name) as name')->get();
        $base->when($week !== 'all', fn (Builder $q) => $q->where('s.reporting_week', $week))
            ->when($farm !== 'all', fn (Builder $q) => $q->where('b.farm_code', $farm));
        $score = (clone $base)->avg('b.score');
        $top = (clone $base)->join('inspection_box_defects as d', 'd.box_id', '=', 'b.id')
            ->leftJoin('inspection_defects as catalog', 'catalog.code', '=', 'd.code')
            ->groupBy('d.code', 'catalog.name')->select('d.code')
            ->selectRaw('coalesce(catalog.name, d.code) as name, sum(d.occurrences) as total')
            ->orderByDesc('total')->orderBy('d.code')->limit(5)->get();
        $result = ['week' => $week, 'farm' => $farm, 'weeks' => $submissions->distinct()->pluck('reporting_week')->push($current)->unique()->sortDesc()->values(),
            'farms' => $farms, 'score' => $score === null ? null : round((float) $score, 2), 'defects' => $top];
        if ($details) {
            $result['rows'] = (clone $base)->join('operational_sites as f', 'f.id', '=', 'b.farm_id')->groupBy('f.name', 'b.farm_code', 'b.farm_id', 'f.archived_at')
                ->select('f.name', 'b.farm_code', 'b.farm_id', 'f.archived_at')->selectRaw('count(*) as boxes, sum(case when b.occurrences > 0 then 1 else 0 end) as affected, sum(b.occurrences) as occurrences')
                ->orderBy('b.farm_code')->get();
            $result['boxes'] = $farm === 'all' ? null : $base->orderBy('b.box_code')->simplePaginate(50, ['b.box_code', 'b.submission_id', 'b.occurrences'])->withQueryString();
        }

        return $result;
    }
}
