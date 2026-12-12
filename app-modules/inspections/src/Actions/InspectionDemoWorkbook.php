<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;

final class InspectionDemoWorkbook
{
    public const CODE = '047';

    public const LAST_ROW = 14;

    /** @return list<string> */
    public static function sampleCodes(Organization $organization, int $year, int $week): array
    {
        $start = CarbonImmutable::now()->setISODate($year, $week, 1);
        abort_unless((int) $start->format('o') === $year, 422, 'Choose a valid ISO week.');
        $dates = [];
        for ($day = 0; $day < 7; $day++) {
            $date = $start->addDays($day);
            if ($date->year === now()->year) {
                $dates[] = $date->format('mdN');
            }
        }
        abort_unless($dates !== [], 422, 'Choose a week containing dates in the current packing year.');
        $farms = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')->whereHas('grower')
            ->get()->map(fn ($farm) => $farm->box_farm_code ?? $farm->code)->filter(fn ($code) => preg_match('/^[0-9]{3}$/D', $code) === 1)->shuffle();
        foreach ($farms as $farm) {
            $available = [];
            foreach ($dates as $date) {
                for ($hour = 4; $hour <= 11; $hour++) {
                    foreach (str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $suffix) {
                        $available[] = sprintf('%02d%s%s%s', $hour, $farm, $date, $suffix);
                    }
                }
            }
            $used = DB::table('inspection_boxes')->where('organization_id', $organization->id)->where('farm_code', $farm)->pluck('box_code')->all();
            $available = array_values(array_diff($available, $used));
            if (count($available) >= 3) {
                shuffle($available);

                return array_slice($available, 0, 3);
            }
        }
        abort(422, 'There are too few available demo box codes for this week.');
    }

    public static function prepare(Spreadsheet $book): void
    {
        $sheet = $book->getSheet(0);

        $sheet->setAutoFilter('B4:P14');
        $sheet->getStyle('A:GO')->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $sheet->getStyle('A1:GO14')->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $sheet->mergeCells('D1:P1')->setCellValue('D1', 'One box per row (5–14). Enter the box code with its leading zero. Choose the product in column A. Date, farm code and grower fill automatically. Correct unknown farm codes before upload.');
        $sheet->getStyle('D1')->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(1)->setRowHeight(45);
        for ($column = 3; $column <= 197; $column++) {
            $letter = Coordinate::stringFromColumnIndex($column);
            if ($sheet->getCell($letter.'5')->isFormula()) {
                continue;
            }
            $style = $sheet->getStyle($letter.'5:'.$letter.self::LAST_ROW);
            $style->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        }
        $sheet->getStyle('A5:A14')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle('C5:C14')->getNumberFormat()->setFormatCode('@');
        foreach ($book->getWorksheetIterator() as $tab) {
            $tab->getProtection()->setSheet(true)->setPassword(bin2hex(random_bytes(16)));
        }
    }
}
