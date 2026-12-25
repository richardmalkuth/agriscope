<?php

namespace App\Actions;

use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Production\Actions\ProductionBatches;
use Modules\Production\Actions\ProductionQuantity;
use Modules\Production\Actions\SaveWeeklyProduction;
use Modules\Production\Actions\WeeklyProductionQuery;

final class GenerateDemoProduction
{
    public function __construct(private ProductionBatches $batches, private SaveWeeklyProduction $save) {}

    public function generate(Organization $org, User $actor, CarbonImmutable $date, string $activity, int $run): int
    {
        abort_unless($org->isPublicDemo() && $actor->trashed() && app()->runningInConsole(), 403);
        $year = (int) $date->format('o');
        $week = (int) $date->format('W');
        $key = $date->format('o-\WW');
        $catalog = $this->batches->catalog($org, true);
        $products = [];
        foreach ($catalog['products'] as $label => $option) {
            $products[$option['product']][] = $label;
        }
        $saved = WeeklyProductionQuery::forYear($org, $year)->where('r.iso_week', $week)->where('r.grade', 'A')
            ->get(['r.farm_id', 'r.product_specification_id', 'r.estimated_boxes', 'r.produced_boxes'])->groupBy('farm_id');
        $lines = [];
        $row = 2;
        $entries = 0;
        foreach ($catalog['farms'] as $code => $farm) {
            $id = $farm['id'];
            $records = $saved->get($id, collect());
            $targets = $records->whereNotNull('estimated_boxes')->pluck('estimated_boxes', 'product_specification_id')->all();
            $actuals = $records->whereNotNull('produced_boxes')->pluck('produced_boxes', 'product_specification_id')->all();
            if ($activity === 'estimate') {
                if ($targets || $actuals) {
                    continue;
                }
                $values = [];
                foreach (collect(array_keys($products))->shuffle()->take(3) as $product) {
                    $values[$product] = (string) random_int(300, 1200);
                }
                $changes = $this->save->preview($org, $id, $year, $week, $values, ProductionQuantity::Estimate);
                $this->save->confirm($org, $actor->id, $id, $year, $week, $changes, ProductionQuantity::Estimate);
                $entries += count($changes);

                continue;
            }
            if ($activity === 'fill' && $actuals) {
                continue;
            }
            if ($activity === 'actual' && ($id + (int) $date->format('W')) % 5 === 0) {
                continue;
            }
            $eligible = array_intersect_key($targets, $products);
            if (! $targets) {
                $eligible = [array_rand($products) => 500];
            }
            $receipt = $date->format('y').'-'.$date->format('md').($activity === 'fill' ? '2' : '1').str_pad((string) $code, 3, '0', STR_PAD_LEFT);
            foreach ($eligible as $product => $target) {
                if (! $target || ($actuals[$product] ?? null) === 0) {
                    continue;
                }
                $labels = $products[$product];
                $lines[$row++] = ['date' => $date->toDateString(), 'receipt' => $receipt, 'farm' => (string) $code,
                    'facility' => (string) array_key_first($farm['facilities']), 'product' => $labels[array_rand($labels)],
                    'quantity' => (string) max(1, round($target * random_int(80, 120) / ($activity === 'fill' ? 100 : 500)))];
            }
        }
        if ($lines) {
            $groups = $this->batches->preview($org, $key, $lines);
            $this->batches->confirm($org, $actor->id, $key, $lines, $groups, $run);
        }

        return $entries + count($lines);
    }
}
