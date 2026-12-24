<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InspectionReport
{
    private const TREND_WEEKS = 8;

    /** @return array<string,mixed> */
    public function data(Organization $organization, Request $request, bool $details = false): array
    {
        $filters = $request->validate(['week' => ['sometimes', 'string', 'regex:/^(all|[0-9]{4}-W(0[1-9]|[1-4][0-9]|5[0-3]))$/D'], 'farm' => ['sometimes', 'string', 'regex:/^(all|[0-9]{3})$/D']]);
        $today = CarbonImmutable::now(InspectionUploadWindow::TIMEZONE);
        $current = $today->format('o-\WW');
        $week = $filters['week'] ?? $current;
        $farm = $filters['farm'] ?? 'all';
        $submissions = DB::table('inspection_submissions')->where('organization_id', $organization->id);
        $base = DB::table('inspection_boxes as b')->join('inspection_submissions as s', 's.id', '=', 'b.submission_id')
            ->where('s.organization_id', $organization->id)->where('b.organization_id', $organization->id);
        $farms = (clone $base)->join('operational_sites as f', 'f.id', '=', 'b.farm_id')
            ->where('f.organization_id', $organization->id)->groupBy('b.farm_code')->orderBy('b.farm_code')
            ->select('b.farm_code as code')->selectRaw('min(f.name) as name')->get();
        $rankingBase = clone $base;
        $base->when($farm !== 'all', fn (Builder $q) => $q->where('b.farm_code', $farm));
        $trend = $details ? null : $this->weeklyTrend(clone $base, $week === 'all' ? $current : $week, $today);
        $trendBase = clone $base;
        $base->when($week !== 'all', fn (Builder $q) => $q->where('s.reporting_week', $week));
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
        } else {
            $result['weeklyTrend'] = $trend;
            $result['farmRankings'] = $this->farmRankings($rankingBase, $organization, $week);
            $result['defectTrend'] = $this->defectTrend($trendBase, array_column($trend ?? [], 'week'));
        }

        return $result;
    }

    /** @return list<array{farmId:int,code:string,name:string,score:float,boxes:int}> */
    private function farmRankings(Builder $boxes, Organization $organization, string $week): array
    {
        return array_values($boxes->when($week !== 'all', fn (Builder $query) => $query->where('s.reporting_week', $week))
            ->join('operational_sites as f', 'f.id', '=', 'b.farm_id')
            ->where('f.organization_id', $organization->id)
            ->groupBy('f.id', 'f.name', 'b.farm_code')->select('f.id', 'f.name', 'b.farm_code')
            ->selectRaw('avg(b.score) as score, count(*) as boxes')
            ->orderByDesc('score')->orderBy('b.farm_code')->orderBy('f.id')->limit(10)->get()
            ->map(fn (object $row): array => [
                'farmId' => (int) $row->id, 'code' => (string) $row->farm_code, 'name' => (string) $row->name,
                'score' => round((float) $row->score, 2), 'boxes' => (int) $row->boxes,
            ])->all());
    }

    /** @param list<string> $weeks
     * @return list<array{code:string,name:string,counts:list<int>}> */
    private function defectTrend(Builder $boxes, array $weeks): array
    {
        $defects = $boxes->whereIn('s.reporting_week', $weeks)
            ->join('inspection_box_defects as d', 'd.box_id', '=', 'b.id')
            ->leftJoin('inspection_defects as catalog', 'catalog.code', '=', 'd.code');
        $top = (clone $defects)->groupBy('d.code', 'catalog.name')->select('d.code')
            ->selectRaw('coalesce(catalog.name, d.code) as name, sum(d.occurrences) as total')
            ->orderByDesc('total')->orderBy('d.code')->limit(5)->get();
        $counts = $defects->whereIn('d.code', $top->pluck('code'))
            ->groupBy('d.code', 's.reporting_week')->select('d.code', 's.reporting_week')
            ->selectRaw('sum(d.occurrences) as total')->get()->groupBy('code');

        return array_values($top->map(function (object $defect) use ($counts, $weeks): array {
            $weeklyCounts = $counts->get($defect->code, collect())->pluck('total', 'reporting_week');

            return ['code' => (string) $defect->code, 'name' => (string) $defect->name,
                'counts' => array_map(fn (string $week): int => (int) $weeklyCounts->get($week, 0), $weeks)];
        })->all());
    }

    /** @return list<array{week:string,score:float|null,boxes:int}> */
    private function weeklyTrend(Builder $boxes, string $endingWeek, CarbonImmutable $today): array
    {
        [$year, $week] = array_map('intval', explode('-W', $endingWeek));
        $end = $today->setISODate($year, $week);
        if ($year < 1 || $end->format('o-\WW') !== $endingWeek) {
            throw ValidationException::withMessages(['week' => 'Select a valid reporting week.']);
        }
        $weeks = array_map(fn (int $offset): string => $end->subWeeks($offset)->format('o-\WW'), range(self::TREND_WEEKS - 1, 0));
        $results = $boxes->whereIn('s.reporting_week', $weeks)->groupBy('s.reporting_week')
            ->select('s.reporting_week')->selectRaw('avg(b.score) as score, count(*) as boxes')
            ->get()->keyBy('reporting_week');

        return array_map(function (string $week) use ($results): array {
            $result = $results->get($week);

            return [
                'week' => $week,
                'score' => $result === null ? null : round((float) $result->score, 2),
                'boxes' => (int) ($result->boxes ?? 0),
            ];
        }, $weeks);
    }
}
