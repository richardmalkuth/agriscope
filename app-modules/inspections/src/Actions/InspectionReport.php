<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InspectionReport
{
    private const NAMES = [
        'CRD' => 'Crownride',
        'NB' => 'New Bruise',
        'NS' => 'New Scar',
        'PB' => 'Pack Bruise',
        'PS' => 'Point Scar',
        'NI' => 'Neck Injury',
        'MF' => 'Mutilated Finger',
        'TB' => 'Transit Bruise',
        'KC' => 'Knife Cut',
        'OS' => 'Old Scar',
        'OB' => 'Old Bruise',
        'MS' => 'Maturity Stain',
        'WS' => 'Watersoak',
        'CS' => 'Corky Scab',
        'NLS' => 'New Latex Stain',
        'OLS' => 'Old Latex Stain',
        'BZ' => 'Bronzing',
        'SPK' => 'Speckling',
        'CB' => 'Chemical Burn',
        'SP' => 'Split Peel',
        'SC' => 'Scratches',
        'OD' => 'Oviposition Damage',
        'NT' => 'Nipple Tip',
        'SB' => 'Sunburn',
        'SS' => 'Sunscald',
        'FRK' => 'Freckle',
        'CE' => 'Cigar End',
        'FS' => 'Fruit Spot',
        'CH' => 'Chimera',
        'MQ' => 'Moquillo',
        'WF' => 'Wild Fingers',
        'SF' => 'Short Finger',
        'UC' => 'Under Calibration',
        'OC' => 'Over Calibration',
        'UW' => 'Underweight',
        'UBP' => 'Unripe Banana Peel',
        'MB' => 'Maturity Bronzing',
        'MH' => 'Mechanical Handling',
        'FR' => 'Fruit Rot',
        'TFF' => 'Thrips Flower Damage',
        'CHR' => 'Crown Rot',
        'CHI' => 'Chilling Injury',
        'PSP' => 'Puncture / Skin Penetration',
        'FF' => 'Fused Fingers',
        'GLS' => 'Green Latex Stain',
        'FRT' => 'Fruit Rust Thrips',
        'DD' => 'Dehanding Damage',
        'UP' => 'Unhealed Puncture',
        'SM' => 'Sooty Mold',
        'SCR' => 'Scarring',
        'AD' => 'Animal Damage',
        'CHS' => 'Chemical Spray',
        'GS' => 'Green Soft',
        'UB' => 'Unacceptable Bruise',
        'CHD' => 'Crown Handling Damage',
        'SGRT' => 'Soft Green Ripened Tolerance',
        'SI' => 'Severe Impact',
        'SMK' => 'Smoke Damage',
        'BC' => 'Broken Crown',
    ];

    /** @return array<string,mixed> */
    public function data(Organization $organization, Request $request, bool $details = false): array
    {
        $filters = $request->validate(['week' => ['sometimes', 'string', 'regex:/^(all|[0-9]{4}-W(0[1-9]|[1-4][0-9]|5[0-3]))$/D'], 'farm' => ['sometimes', 'string', 'regex:/^(all|[0-9]{3})$/D']]);
        $current = now(InspectionUploadWindow::TIMEZONE)->format('o-\WW');
        $week = $filters['week'] ?? $current;
        $farm = $filters['farm'] ?? 'all';
        $submissions = DB::table('inspection_submissions')->where('organization_id', $organization->id);
        $base = DB::table('inspection_boxes as b')->join('inspection_submissions as s', 's.id', '=', 'b.submission_id')
            ->where('s.organization_id', $organization->id)->where('b.organization_id', $organization->id);
        $farms = (clone $base)->join('operational_sites as f', 'f.id', '=', 'b.farm_id')
            ->where('f.organization_id', $organization->id)->groupBy('b.farm_code')->orderBy('b.farm_code')
            ->select('b.farm_code as code')->selectRaw('min(f.name) as name')->get();
        $base->when($week !== 'all', fn (Builder $q) => $q->where('s.reporting_week', $week))
            ->when($farm !== 'all', fn (Builder $q) => $q->where('b.farm_code', $farm));
        $score = (clone $base)->avg('b.score');
        $top = (clone $base)->join('inspection_box_defects as d', 'd.box_id', '=', 'b.id')->groupBy('d.code')
            ->select('d.code')->selectRaw('sum(d.occurrences) as total')->orderByDesc('total')->orderBy('d.code')->limit(5)->get();
        foreach ($top as $defect) {
            $defect->name = self::NAMES[$defect->code] ?? $defect->code;
        }
        $result = ['week' => $week, 'farm' => $farm, 'weeks' => $submissions->distinct()->pluck('reporting_week')->push($current)->unique()->sortDesc()->values(),
            'farms' => $farms, 'score' => $score === null ? null : round((float) $score, 2), 'defects' => $top];
        if ($details) {
            $result['rows'] = (clone $base)->join('operational_sites as f', 'f.id', '=', 'b.farm_id')->groupBy('f.name', 'b.farm_code', 'b.farm_id')
                ->select('f.name', 'b.farm_code')->selectRaw('count(*) as boxes, sum(case when b.occurrences > 0 then 1 else 0 end) as affected, sum(b.occurrences) as occurrences')
                ->orderBy('b.farm_code')->get();
            $result['boxes'] = $farm === 'all' ? null : $base->orderBy('b.box_code')->simplePaginate(50, ['b.box_code', 'b.submission_id', 'b.occurrences'])->withQueryString();
        }

        return $result;
    }
}
