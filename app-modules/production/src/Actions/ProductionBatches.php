<?php

namespace Modules\Production\Actions;

use App\Actions\InspectionCatalog;
use App\Actions\ReportingCalendar;
use App\Models\Organization;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Line array{date:string,receipt:string,farm:string,facility:string,product:string,quantity:string}
 * @phpstan-type Catalog array{farms:array<int|string,array{id:int,name:string,facilities:array<int|string,int>}>,products:array<string,array{id:int,product:int,customer:int}>}
 */
final class ProductionBatches
{
    /** @return Catalog */
    public function catalog(Organization $org, bool $lock = false): array
    {
        $query = DB::table('farm_facility_assignments as a')
            ->join('operational_sites as f', 'f.id', '=', 'a.farm_id')
            ->join('operational_sites as p', 'p.id', '=', 'a.facility_id')
            ->where('a.organization_id', $org->id)->where('f.organization_id', $org->id)->where('p.organization_id', $org->id)
            ->whereNull('f.archived_at')->whereNull('p.archived_at')->whereNotNull('f.box_farm_code')
            ->orderBy('f.id')->orderBy('p.id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $farms = [];
        foreach ($query->get(['f.id', 'f.box_farm_code', 'f.name', 'p.code', 'a.facility_id']) as $row) {
            $farms[$row->box_farm_code] ??= ['id' => $row->id, 'name' => $row->name, 'facilities' => []];
            $farms[$row->box_farm_code]['facilities'][$row->code] = $row->facility_id;
        }
        $products = [];
        $ids = DB::table('customer_product_specifications')->where('organization_id', $org->id)->pluck('product_specification_id', 'id');
        foreach (InspectionCatalog::options($org, $lock) as $label => $option) {
            $products[$label] = ['id' => $option['id'], 'product' => $ids[$option['id']], 'customer' => $option['customer_id']];
        }
        if (! $farms || ! $products) {
            throw ValidationException::withMessages(['workbook' => 'An active farm with a box code and packing facility and an enabled customer product are required.']);
        }

        return compact('farms', 'products');
    }

    /** @param array<int,Line> $lines
     * @return list<array<string,mixed>> */
    public function preview(Organization $org, string $week, array $lines, bool $lock = false): array
    {
        $catalog = $this->catalog($org, $lock);
        $saved = [];
        foreach (DB::table('production_batches')->where('organization_id', $org->id)->whereIn('batch_delivery_receipt_number', array_unique(array_column($lines, 'receipt')))->get(['farm_id', 'batch_delivery_receipt_number']) as $batch) {
            $saved[$batch->farm_id][$batch->batch_delivery_receipt_number] = true;
        }
        $groups = [];
        $errors = [];
        foreach ($lines as $row => $line) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $line['date']);
            $receipt = $line['receipt'];
            $farm = $catalog['farms'][$line['farm']] ?? null;
            $product = $catalog['products'][$line['product']] ?? null;
            $facility = $line['facility'];
            if ($farm && $facility === '' && count($farm['facilities']) === 1) {
                $facility = (string) array_key_first($farm['facilities']);
            }
            $key = $line['farm'].'/'.$receipt;
            $group = $groups[$key] ?? null;
            $error = match (true) {
                ! $date || $date->format('Y-m-d') !== $line['date'] || $date->format('o-\WW') !== $week => "Enter a valid production date in {$week}.",
                ! preg_match('/^\d{2}-[0-9A-Z][0-9A-Z-]{0,60}$/D', $receipt) || ! str_starts_with($receipt, $date->format('y').'-') => 'Enter the full delivery receipt number beginning with '.$date->format('y').'-.',
                ! $farm => 'Choose an active farm code from Farms.',
                ! isset($farm['facilities'][$facility]) => 'Choose a packing facility assigned to this farm.',
                ! $product => 'Choose an active product, customer and market from Products.',
                ! preg_match('/^\d{1,15}$/D', $line['quantity']) => 'Enter a non-negative whole number of boxes.',
                isset($saved[$farm['id']][$receipt]) => "Receipt {$receipt} was already confirmed for this farm. Edit the batch in the farm report.",
                $group && ($group['date'] !== $line['date'] || $group['facility'] !== $facility) => "Use one production date and facility for receipt {$receipt} at this farm.",
                isset($group['changes'][$product['id']]) => "Consolidate repeated product and customer lines for receipt {$receipt} into one quantity.",
                default => null,
            };
            if ($error) {
                $errorKey = 'workbook.'.count($errors);
                $errors[$errorKey] = "Row {$row}: {$error}";
                if (count($errors) >= 20) {
                    break;
                }

                continue;
            }
            $groups[$key] ??= ['farmId' => $farm['id'], 'farm' => $line['farm'].' · '.$farm['name'], 'date' => $line['date'], 'facility' => $facility, 'facilityId' => $farm['facilities'][$facility], 'receipt' => $receipt];
            $groups[$key]['changes'][$product['id']] = ['id' => $product['id'], 'customerId' => $product['customer'], 'productId' => $product['product'], 'specification' => $line['product'], 'after' => (string) (int) $line['quantity']];
        }
        if ($errors || ! $groups) {
            throw ValidationException::withMessages($errors ?: ['workbook' => 'Enter at least one receipt line.']);
        }
        foreach ($groups as &$batchGroup) {
            $batchGroup['changes'] = array_values($batchGroup['changes']);
        }

        return array_values($groups);
    }

    /** @param array<int,Line> $lines
     * @param list<array<string,mixed>> $groups */
    public function confirm(Organization $org, int $actor, string $week, array $lines, array $groups, ?int $run): void
    {
        DB::transaction(function () use ($org, $actor, $week, $lines, $groups, $run) {
            Organization::whereKey($org->id)->lockForUpdate()->firstOrFail();
            if ($this->preview($org, $week, $lines, true) !== $groups) {
                throw ValidationException::withMessages(['entries' => 'The production catalog changed. Preview the workbook again.']);
            }
            $totals = [];
            $now = now();
            foreach ($groups as $group) {
                $farm = $group['farmId'];
                $id = DB::table('production_batches')->insertGetId(['organization_id' => $org->id, 'farm_id' => $farm, 'facility_id' => $group['facilityId'], 'production_date' => $group['date'], 'batch_delivery_receipt_number' => $group['receipt'], 'created_by' => $actor, 'import_id' => $run, 'created_at' => $now, 'updated_at' => $now]);
                $items = [];
                foreach ($group['changes'] as $change) {
                    $items[] = ['organization_id' => $org->id, 'production_batch_id' => $id, 'customer_product_specification_id' => $change['id'], 'quantity' => $change['after'], 'created_at' => $now, 'updated_at' => $now];
                    $product = $change['productId'];
                    $totals[$farm][$product] = ($totals[$farm][$product] ?? 0) + (int) $change['after'];
                }
                DB::table('production_batch_items')->insert($items);
            }
            [$year,$number] = array_map('intval', explode('-W', $week));
            foreach ($totals as $farm => $deltas) {
                $this->apply($org, $actor, $farm, $year, $number, $deltas);
            }
        }, 3);
    }

    /** @param array<int,int> $deltas */
    private function apply(Organization $org, int $actor, int $farm, int $year, int $week, array $deltas, ?int $item = null): void
    {
        $current = WeeklyProductionQuery::forYear($org, $year)->where('r.farm_id', $farm)->where('r.iso_week', $week)->where('r.grade', 'A')->pluck('r.produced_boxes', 'r.product_specification_id');
        $values = [];
        foreach ($deltas as $product => $delta) {
            $values[$product] = (string) ((int) $current->get($product, 0) + $delta);
        }
        $save = new SaveWeeklyProduction;
        $changes = $save->preview($org, $farm, $year, $week, $values);
        $save->confirm($org, $actor, $farm, $year, $week, $changes, ProductionQuantity::Actual, $item !== null, $item);
    }

    public static function items(Organization $org, int $farm, int $year, int $week): Builder
    {
        $range = (new ReportingCalendar($year))->week($week);

        return DB::table('production_batch_items as i')->join('production_batches as b', 'b.id', '=', 'i.production_batch_id')
            ->join('customer_product_specifications as a', 'a.id', '=', 'i.customer_product_specification_id')
            ->join('customers as c', 'c.id', '=', 'a.customer_id')->join('markets as m', 'm.id', '=', 'a.market_id')
            ->join('operational_sites as p', 'p.id', '=', 'b.facility_id')
            ->where('b.organization_id', $org->id)->where('b.farm_id', $farm)
            ->whereBetween('b.production_date', [$range->start->format('Y-m-d'), $range->lastDay()->format('Y-m-d')]);
    }

    public function edit(Organization $org, int $actor, int $farm, int $year, int $week, int $product, int $item, int $before, int $after): void
    {
        Organization::whereKey($org->id)->lockForUpdate()->firstOrFail();
        $line = self::items($org, $farm, $year, $week)->where('i.id', $item)->where('a.product_specification_id', $product)->lockForUpdate()->first(['i.quantity']);
        abort_unless($line !== null, 404);
        if ((int) $line->quantity !== $before || $after === $before) {
            throw ValidationException::withMessages(['entries' => 'Refresh the batch and enter a changed quantity.']);
        }
        $limit = max(100, intdiv($before, 2));
        if (abs($after - $before) > $limit) {
            throw ValidationException::withMessages(['actual' => "Actual boxes can change by up to {$limit} boxes from the saved value."]);
        }
        DB::table('production_batch_edits')->insert(['organization_id' => $org->id, 'item_id' => $item, 'user_id' => $actor, 'previous_boxes' => $before, 'new_boxes' => $after, 'created_at' => now()]);
        DB::table('production_batch_items')->where('organization_id', $org->id)->where('id', $item)->update(['quantity' => $after, 'updated_at' => now()]);
        $this->apply($org, $actor, $farm, $year, $week, [$product => $after - $before], $item);
    }
}
