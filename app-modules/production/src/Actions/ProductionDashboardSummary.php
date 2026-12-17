<?php

namespace Modules\Production\Actions;

use App\Actions\ReportingCalendar;
use App\Actions\WeeklyWorkbookWindow;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProductionDashboardSummary
{
    /** @return array{week:string,weeks:list<string>,estimatedBoxes:int|null,producedBoxes:int|null,variance:int|null,attainment:string|null,incomplete:bool} */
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
            ->where('r.iso_year', $year)
            ->where('r.iso_week', $weekNumber)
            ->where('c.code', 'banana');
        $totals = (clone $records)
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

        $weeks = DB::table('weekly_production_records as r')
            ->join('commodities as c', 'c.id', '=', 'r.commodity_id')
            ->where('r.organization_id', $organization->id)
            ->where('c.code', 'banana')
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
        ];
    }
}
