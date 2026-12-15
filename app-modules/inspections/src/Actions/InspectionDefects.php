<?php

namespace Modules\Inspections\Actions;

use Illuminate\Support\Facades\DB;

final class InspectionDefects
{
    /** @return array<string,bool> Active defect codes keyed to whether they count every finger. */
    public static function activeCountingRules(bool $lock = false): array
    {
        $defects = DB::table('inspection_defects')->where('active', true);
        if ($lock) {
            $defects->sharedLock();
        }

        return $defects->pluck('counts_all_fingers', 'code')->map(fn ($rule): bool => (bool) $rule)->all();
    }
}
