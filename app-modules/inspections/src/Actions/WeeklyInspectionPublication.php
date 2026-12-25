<?php

namespace Modules\Inspections\Actions;

use App\Actions\CustomerPortalAccess;
use App\Actions\ReportingCalendar;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class WeeklyInspectionPublication
{
    /** @return array{start:string,end:string} */
    public static function dates(string $week): array
    {
        $range = (new ReportingCalendar((int) substr($week, 0, 4)))->week((int) substr($week, -2));

        return ['start' => $range->start->format('Y-m-d'), 'end' => $range->lastDay()->format('Y-m-d')];
    }

    public static function latest(Organization $org): string
    {
        return now(InspectionUploadWindow::TIMEZONE)->subWeeks($org->isPublicDemo() ? 2 : 1)->format('o-\WW');
    }

    /** @param list<int> $farmIds */
    public function publish(Organization $organization, string $week, array $farmIds, int $userId): void
    {
        if ($week > self::latest($organization)) {
            throw ValidationException::withMessages(['week' => 'The upload window is still open.']);
        }
        DB::transaction(function () use ($organization, $week, $farmIds, $userId): void {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $rows = $this->staffRows($organization, $week)->keyBy('id');
            foreach ($farmIds as $farmId) {
                $farm = $rows->get($farmId);
                if ($farm === null || $farm['boxes'] === 0) {
                    throw ValidationException::withMessages(['farm_ids' => 'Every selected farm must have confirmed inspections for this week.']);
                }
                if ($farm['published']) {
                    continue;
                }
                DB::table('inspection_weekly_publications')->insert([
                    'organization_id' => $organization->id, 'farm_id' => $farmId, 'reporting_week' => $week,
                    'published_by' => $userId, 'published_at' => now(),
                ]);
                DB::table('audit_events')->insert([
                    'organization_id' => $organization->id, 'user_id' => $userId,
                    'action' => 'inspection_week.published', 'occurred_at' => now(),
                    'details' => json_encode(['farm_id' => $farmId, 'week' => $week], JSON_THROW_ON_ERROR),
                ]);
            }
        }, 3);

    }

    public function boxes(int $organizationId): Builder
    {
        return DB::table('inspection_boxes as b')
            ->join('inspection_submissions as s', function (JoinClause $join): void {
                $join->on('s.id', '=', 'b.submission_id')->on('s.organization_id', '=', 'b.organization_id');
            })->where('b.organization_id', $organizationId);
    }

    /** @return Collection<int,array{id:int,name:string,code:string,boxes:int,score:float|null,published:bool}> */
    public function staffRows(Organization $organization, string $week): Collection
    {
        $totals = $this->boxes($organization->id)->where('s.reporting_week', $week)
            ->groupBy('b.farm_id')->select('b.farm_id')
            ->selectRaw('min(b.farm_code) as box_code, count(*) as boxes, avg(b.score) as score');

        return DB::table('operational_sites as f')->join('operational_site_types as t', 't.id', '=', 'f.operational_site_type_id')
            ->leftJoinSub($totals, 'totals', 'totals.farm_id', '=', 'f.id')
            ->leftJoin('inspection_weekly_publications as p', function (JoinClause $join) use ($week): void {
                $join->on('p.organization_id', '=', 'f.organization_id')->on('p.farm_id', '=', 'f.id')->where('p.reporting_week', $week);
            })->where('f.organization_id', $organization->id)->where('t.name', 'Farm')
            ->where(fn (Builder $query) => $query->whereNull('f.archived_at')->orWhereNotNull('totals.farm_id'))
            ->select(['f.id', 'f.name', 'p.published_at'])
            ->selectRaw('coalesce(totals.box_code, f.box_farm_code, f.code) as code, coalesce(totals.boxes, 0) as boxes, totals.score')
            ->orderBy('code')->orderBy('f.id')->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id, 'name' => (string) $row->name, 'code' => (string) $row->code,
                'boxes' => (int) $row->boxes, 'score' => $row->score === null ? null : round((float) $row->score, 2),
                'published' => $row->published_at !== null,
            ]);
    }

    /** @return array{data:list<array<string,mixed>>,prev_page_url:string|null,next_page_url:string|null} */
    public function customerRows(CustomerPortalAccess $access): array
    {
        $customer = $access->customer;
        $visible = $this->boxes($customer->organization_id)
            ->join('inspection_weekly_publications as p', function (JoinClause $join): void {
                $join->on('p.organization_id', '=', 'b.organization_id')->on('p.farm_id', '=', 'b.farm_id')
                    ->on('p.reporting_week', '=', 's.reporting_week');
            })->where('b.customer_id', $customer->id);
        $siteIds = $access->restrictedSiteIds();
        if ($siteIds !== null) {
            $visible->whereIn('b.farm_id', $siteIds);
        }

        $rows = (clone $visible)->join('operational_sites as f', 'f.id', '=', 'b.farm_id')
            ->groupBy('s.reporting_week', 'b.farm_id', 'f.name')
            ->select(['s.reporting_week as week', 'b.farm_id', 'f.name'])
            ->selectRaw('min(b.farm_code) as code, count(*) as boxes, avg(b.score) as score')
            ->orderByDesc('week')->orderBy('b.farm_id')->simplePaginate(20);
        $page = ['data' => [], 'prev_page_url' => $rows->previousPageUrl(), 'next_page_url' => $rows->nextPageUrl()];
        if ($rows->isEmpty()) {
            return $page;
        }

        $ranked = (clone $visible)->join('inspection_box_defects as d', 'd.box_id', '=', 'b.id')
            ->where(function (Builder $query) use ($rows): void {
                foreach ($rows->items() as $row) {
                    $query->orWhere(['s.reporting_week' => $row->week, 'b.farm_id' => $row->farm_id]);
                }
            })->groupBy('s.reporting_week', 'b.farm_id', 'd.code')
            ->select(['s.reporting_week as week', 'b.farm_id', 'd.code'])
            ->selectRaw('sum(d.occurrences) as total, row_number() over (
                partition by s.reporting_week, b.farm_id order by sum(d.occurrences) desc, d.code
            ) as defect_rank');
        $defects = DB::query()->fromSub($ranked, 'ranked')
            ->leftJoin('inspection_defects as catalog', 'catalog.code', '=', 'ranked.code')
            ->select('ranked.*')->selectRaw('coalesce(catalog.name, ranked.code) as name')->where('defect_rank', '<=', 5)
            ->orderBy('defect_rank')->get()->groupBy(fn (object $row): string => $row->week.':'.$row->farm_id);

        $page['data'] = array_map(fn (stdClass $row): array => [
            'week' => $row->week, 'name' => (string) $row->name, 'code' => (string) $row->code, 'farmId' => (int) $row->farm_id,
            'boxes' => (int) $row->boxes, 'score' => round((float) $row->score, 2),
            'defects' => ($defects->get($row->week.':'.$row->farm_id) ?? collect())->map(fn (stdClass $defect): array => [
                'code' => $defect->code, 'name' => $defect->name, 'total' => (int) $defect->total,
            ])->all(),
        ] + self::dates($row->week), array_values($rows->items()));

        return $page;
    }
}
