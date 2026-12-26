<?php

namespace App\Actions;

use App\Models\Organization;
use Modules\Production\Actions\WeeklyProductionQuery;

final class ProductionSample
{
    /** @param list<int> $products
     * @return array<int,string>
     */
    public static function estimates(array $products): array
    {
        shuffle($products);
        $targets = [];
        foreach (array_slice($products, 0, 3) as $id) {
            $targets[$id] = (string) random_int(300, 1200);
        }

        return $targets;
    }

    /** @return array<int,array<int,\stdClass>> */
    public static function recorded(Organization $organization, int $year, int $week): array
    {
        $saved = [];
        foreach (WeeklyProductionQuery::forYear($organization, $year)->where('r.iso_week', $week)->whereColumn('s.grade', 'r.grade')
            ->get(['r.farm_id', 'r.product_specification_id', 'r.estimated_boxes', 'r.produced_boxes']) as $row) {
            $saved[$row->farm_id][$row->product_specification_id] = $row;
        }

        return $saved;
    }
}
