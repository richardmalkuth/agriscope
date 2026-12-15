<?php

namespace App\Actions;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;

final class InspectionCatalog
{
    /** @return array<string,array{id:int,customer_id:int,hand_code:string,brand:string,consignee:string,market:string}> */
    public static function options(Organization $org, bool $lock = false): array
    {
        $query = DB::table('customer_product_specifications as a')
            ->join('product_specifications as s', 's.id', '=', 'a.product_specification_id')
            ->join('customers as c', 'c.id', '=', 'a.customer_id')->join('markets as m', 'm.id', '=', 'a.market_id')
            ->where('a.organization_id', $org->id)->where('s.enabled', true)->where('s.grade', 'A')->whereNull('c.archived_at')
            ->orderBy('s.brand')->orderBy('s.pack_type')->orderBy('s.packs_per_box')->orderBy('c.name')->orderBy('m.name');
        if ($lock) {
            $query->sharedLock();
        }
        $options = [];
        foreach ($query->get(['a.id', 'a.customer_id', 's.brand', 's.pack_type', 's.packs_per_box', 's.nominal_box_weight_kg', 'c.name as consignee', 'm.name as market']) as $row) {
            $pack = $row->pack_type === 'HP' ? 'hands' : 'clusters';
            $label = sprintf('%s · %s · %d %s · %s kg · %s · %s [#%d]', $row->brand, $row->pack_type, $row->packs_per_box, $pack, (float) $row->nominal_box_weight_kg, $row->consignee, $row->market, $row->id);
            $options[$label] = ['id' => $row->id, 'customer_id' => $row->customer_id, 'hand_code' => ($row->pack_type === 'CP' ? 'CL' : '').$row->packs_per_box, 'brand' => $row->brand, 'consignee' => $row->consignee, 'market' => $row->market];
        }

        return $options;
    }
}
