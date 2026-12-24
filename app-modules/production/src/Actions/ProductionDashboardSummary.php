<?php

namespace Modules\Production\Actions;

use App\Actions\ReportingCalendar;
use App\Actions\WeeklyWorkbookWindow;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProductionDashboardSummary
{
    /** @return array{week:string,weeks:list<string>,estimatedBoxes:int|null,producedBoxes:int|null,variance:int|null,attainment:string|null,incomplete:bool,weeklyTrend:list<array{week:string,estimatedBoxes:int|null,producedBoxes:int|null,incomplete:bool}>,farmRankings:list<array{farmId:int,name:string,code:string,estimatedBoxes:int,producedBoxes:int,attainment:float}>} */
    public function data(Organization $organization, ?string $requestedWeek): array
    {
        $currentWeek = CarbonImmutable::now(WeeklyWorkbookWindow::TIMEZONE)->format('o-\\WW');
        $week = $requestedWeek ?? $currentWeek;
        if (! preg_match('/^[0-9]{4}-W(?:0[1-9]|[1-4][0-9]|5[0-3])$/D', $week)) {
            throw ValidationException::withMessages(['week' => 'Select a valid reporting week.']);
        }

        [$year, $weekNumber] = array_map('intval', explode('-W', $week));
        try {
            (new ReportingCalendar($year))->periodForWeek($weekNumber);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['week' => 'Select a valid reporting week.']);
        }

        $records = DB::table('weekly_production_records as r')
            ->join('commodities as c', 'c.id', '=', 'r.commodity_id')
            ->where('r.organization_id', $organization->id)
            ->where('c.code', 'banana');
        $selectedRecords = (clone $records)->where('r.iso_year', $year)->where('r.iso_week', $weekNumber);
        $totals = (clone $selectedRecords)
            ->selectRaw('sum(r.estimated_boxes) as estimated_boxes, sum(r.produced_boxes) as produced_boxes')
            ->selectRaw('sum(case when (r.estimated_boxes is null) <> (r.produced_boxes is null) then 1 else 0 end) as incomplete_rows')
            ->first();

        $estimatedBoxes = $totals?->estimated_boxes === null ? null : (int) $totals->estimated_boxes;
        $producedBoxes = $totals?->produced_boxes === null ? null : (int) $totals->produced_boxes;
        $incomplete = (int) ($totals->incomplete_rows ?? 0) > 0;
        $attainment = null;
        if ($estimatedBoxes !== null || $producedBoxes !== null) {
            $attainment = $incomplete || $estimatedBoxes === null || $producedBoxes === null
                ? 'Incomplete'
                : ($estimatedBoxes === 0 ? 'No positive target' : number_format($producedBoxes / $estimatedBoxes * 100, 1).'%');
        }

        $weeks = (clone $records)
            ->select('r.iso_year', 'r.iso_week')->distinct()->get()
            ->map(static fn (object $record): string => sprintf('%04d-W%02d', $record->iso_year, $record->iso_week));
        $weeks = array_values(collect([$currentWeek, $week, ...$weeks])->unique()->sortDesc()->all());

        return [
            'week' => $week,
            'weeks' => $weeks,
            'estimatedBoxes' => $estimatedBoxes,
            'producedBoxes' => $producedBoxes,
            'variance' => ! $incomplete && $estimatedBoxes !== null && $producedBoxes !== null ? $producedBoxes - $estimatedBoxes : null,
            'attainment' => $attainment,
            'incomplete' => $incomplete,
            'weeklyTrend' => $this->weeklyTrend(clone $records, $year, $weekNumber),
            'farmRankings' => $this->farmRankings($selectedRecords, $organization),
        ];
    }

    /** @return list<array{week:string,estimatedBoxes:int|null,producedBoxes:int|null,incomplete:bool}> */
    private function weeklyTrend(Builder $records, int $year, int $week): array
    {
        $end = CarbonImmutable::now(WeeklyWorkbookWindow::TIMEZONE)->setISODate($year, $week);
        $dates = array_map(fn (int $offset): CarbonImmutable => $end->subWeeks($offset), range(7, 0));
        $results = $records->where(function (Builder $query) use ($dates): void {
            foreach ($dates as $date) {
                $query->orWhere(fn (Builder $week) => $week->where('r.iso_year', (int) $date->format('o'))->where('r.iso_week', (int) $date->format('W')));
            }
        })->groupBy('r.iso_year', 'r.iso_week')->select('r.iso_year', 'r.iso_week')
            ->selectRaw('sum(r.estimated_boxes) as estimated_boxes, sum(r.produced_boxes) as produced_boxes')
            ->selectRaw('sum(case when (r.estimated_boxes is null) <> (r.produced_boxes is null) then 1 else 0 end) as incomplete_rows')
            ->get()->keyBy(fn (object $row): string => sprintf('%04d-W%02d', $row->iso_year, $row->iso_week));

        return array_map(function (CarbonImmutable $date) use ($results): array {
            $week = $date->format('o-\\WW');
            $result = $results->get($week);

            return [
                'week' => $week,
                'estimatedBoxes' => $result?->estimated_boxes === null ? null : (int) $result->estimated_boxes,
                'producedBoxes' => $result?->produced_boxes === null ? null : (int) $result->produced_boxes,
                'incomplete' => (int) ($result->incomplete_rows ?? 0) > 0,
            ];
        }, $dates);
    }

    /** @return list<array{farmId:int,name:string,code:string,estimatedBoxes:int,producedBoxes:int,attainment:float}> */
    private function farmRankings(Builder $records, Organization $organization): array
    {
        return array_values($records->join('operational_sites as f', 'f.id', '=', 'r.farm_id')
            ->where('f.organization_id', $organization->id)
            ->groupBy('f.id', 'f.name', 'f.code')
            ->select('f.id', 'f.name', 'f.code')
            ->selectRaw('sum(r.estimated_boxes) as estimated_boxes, sum(r.produced_boxes) as produced_boxes')
            ->selectRaw('100.0 * sum(r.produced_boxes) / nullif(sum(r.estimated_boxes), 0) as attainment')
            ->havingRaw('sum(r.estimated_boxes) > 0 and sum(case when (r.estimated_boxes is null) <> (r.produced_boxes is null) then 1 else 0 end) = 0')
            ->orderByDesc('attainment')->orderBy('f.code')->orderBy('f.id')->limit(10)->get()
            ->map(fn (object $row): array => [
                'farmId' => (int) $row->id, 'name' => (string) $row->name, 'code' => (string) $row->code,
                'estimatedBoxes' => (int) $row->estimated_boxes, 'producedBoxes' => (int) $row->produced_boxes,
                'attainment' => round((float) $row->attainment, 1),
            ])->all());
    }
}
