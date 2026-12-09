<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class InspectionWorkbookTemplate
{
    public const LOOKUP_SHEET = 'Growers';

    public function write(Organization $organization, string $destination): void
    {
        $book = IOFactory::load(__DIR__.'/../../resources/templates/pre-departure-v2.xlsx');
        try {
            $inspection = $book->getSheet(0);
            $inspection->setTitle('Pre-departure');
            $lookup = $book->createSheet()->setTitle(self::LOOKUP_SHEET);
            $lookup->fromArray([['Box farm code', 'Grower name']]);
            $farms = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')
                ->whereHas('grower')->with('grower:id,name')->orderByRaw('COALESCE(box_farm_code, code)')
                ->get(['grower_id', 'code', 'box_farm_code']);
            $last = 1;
            foreach ($farms as $farm) {
                $code = $farm->box_farm_code ?? $farm->code;
                if (! preg_match('/^[0-9]{3}$/D', $code)) {
                    continue;
                }
                $last++;
                $lookup->setCellValueExplicit("A{$last}", $code, DataType::TYPE_STRING);
                $lookup->setCellValueExplicit("B{$last}", $farm->grower->name, DataType::TYPE_STRING);
            }
            $lookup->getStyle('A1:B1')->getFont()->setBold(true);
            $lookup->getColumnDimension('A')->setWidth(18);
            $lookup->getColumnDimension('B')->setAutoSize(true);
            $lookup->freezePane('A2');
            $lookup->getProtection()->setSheet(true);
            $limit = max(2, $last);
            $end = $inspection->getHighestRow();
            for ($row = 5; $row <= $end; $row++) {
                $inspection->setCellValue("E{$row}", sprintf('=IF(D%1$d="","",IFERROR(VLOOKUP(D%1$d,Growers!$A$2:$B$%2$d,2,FALSE),"Unknown farm code"))', $row, $limit));
            }
            $inspection->getStyle("E5:E{$end}")->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
            $book->setActiveSheetIndex(0);
            (new Xlsx($book))->setPreCalculateFormulas(false)->save($destination);
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
