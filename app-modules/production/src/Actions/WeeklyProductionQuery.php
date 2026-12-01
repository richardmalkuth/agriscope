<?php

namespace Modules\Production\Actions;

use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class WeeklyProductionQuery
{
    public static function forYear(Organization $organization, int $year): Builder
    {
        return DB::table('weekly_production_records as r')
            ->join('operational_sites as f', 'f.id', '=', 'r.farm_id')
            ->join('product_specifications as s', 's.id', '=', 'r.product_specification_id')
            ->join('commodities as c', 'c.id', '=', 'r.commodity_id')
            ->where('r.organization_id', $organization->id)->where('r.iso_year', $year)->where('c.code', 'banana');
    }
}
