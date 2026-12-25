<?php

namespace Modules\Production\Actions;

use App\Actions\WeeklyWorkbookWindow;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @phpstan-type Change array{id:int, specification:string, grade:string, before:?string, after:string} */
final class SaveWeeklyProduction
{
    /** @param array<int, string> $quantities
     * @return list<Change>
     */
    public function preview(Organization $organization, int $farmId, int $year, int $week, array $quantities, ProductionQuantity $kind = ProductionQuantity::Actual): array
    {
        $farm = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')->whereKey($farmId)->lockForUpdate()->first();
        if (! $farm) {
            throw ValidationException::withMessages(['farm_id' => 'Select a farm in this organization.']);
        }
        $items = $organization->productSpecifications()->where('enabled', true)->whereKey(array_keys($quantities))->orderBy('id')->sharedLock()->get();
        if ($items->count() !== count($quantities)) {
            throw ValidationException::withMessages(['entries' => 'An item is unavailable. Reload the entry form and review your quantities.']);
        }

        $records = $this->records($organization, $farmId, $year, $week)->whereIn('product_specification_id', array_keys($quantities))->get();
        $current = [];
        foreach ($records as $record) {
            $current[$record->product_specification_id][$record->grade] = $record;
        }
        $changes = [];
        $protectConfirmedEstimates = $kind === ProductionQuantity::Estimate && ! WeeklyWorkbookWindow::isCurrentWeek($year, $week);
        foreach ($items as $item) {
            $record = $current[$item->id][$item->grade] ?? null;
            $value = $record->{$kind->column()} ?? null;
            $before = $value === null ? null : (string) $value;
            $after = $quantities[$item->id];
            if ($before !== $after) {
                if ($protectConfirmedEstimates && ($record->produced_boxes ?? null) !== null) {
                    throw ValidationException::withMessages(['entries' => "The estimate for {$farm->name}, {$item->brand} (grade {$item->grade}) can only be changed during its reporting week once actual production has been confirmed."]);
                }
                $changes[] = ['id' => $item->id, 'specification' => sprintf('%s · %s %d · %s kg', $item->brand, $item->pack_type, $item->packs_per_box, (float) $item->nominal_box_weight_kg), 'grade' => $item->grade, 'before' => $before, 'after' => $after];
            }
        }

        return $changes;
    }

    /** @param list<Change> $changes */
    public function confirm(Organization $organization, int $actorId, int $farmId, int $year, int $week, array $changes, ProductionQuantity $kind = ProductionQuantity::Actual, bool $fromReport = false, ?int $batchItem = null): void
    {
        DB::transaction(function () use ($organization, $actorId, $farmId, $year, $week, $changes, $kind, $fromReport, $batchItem) {
            $current = $this->preview($organization, $farmId, $year, $week, array_column($changes, 'after', 'id'), $kind);
            if ($current !== $changes) {
                throw ValidationException::withMessages(['entries' => 'The catalog or recorded quantities changed. Preview the entries again before confirming.']);
            }
            $commodityId = DB::table('commodities')->where('code', 'banana')->soleValue('id');
            $now = now();
            $rows = [];
            foreach ($changes as $change) {
                $rows[] = ['organization_id' => $organization->id, 'farm_id' => $farmId, 'commodity_id' => $commodityId,
                    'iso_year' => $year, 'iso_week' => $week, 'product_specification_id' => $change['id'], 'grade' => $change['grade'],
                    $kind->column() => $change['after'], 'updated_at' => $now, 'created_at' => $now];
            }
            DB::table('weekly_production_records')->upsert($rows,
                ['organization_id', 'iso_year', 'iso_week', 'farm_id', 'commodity_id', 'product_specification_id', 'grade'],
                [$kind->column(), 'updated_at']);
            DB::table('audit_events')->insert(['organization_id' => $organization->id, 'user_id' => $actorId, 'action' => $kind === ProductionQuantity::Estimate ? 'production.estimate_confirmed' : 'production.week_confirmed',
                'occurred_at' => $now, 'details' => json_encode(['farm_id' => $farmId, 'year' => $year, 'week' => $week, 'changes' => $changes]
                    + ($fromReport ? array_filter(['source' => 'farm_report', 'batch_item_id' => $batchItem]) : []), JSON_THROW_ON_ERROR)]);
        });
    }

    private function records(Organization $organization, int $farmId, int $year, int $week): Builder
    {
        return DB::table('weekly_production_records')->where('organization_id', $organization->id)->where('farm_id', $farmId)
            ->where('iso_year', $year)->where('iso_week', $week)->where('commodity_id', DB::table('commodities')->select('id')->where('code', 'banana'));
    }
}
