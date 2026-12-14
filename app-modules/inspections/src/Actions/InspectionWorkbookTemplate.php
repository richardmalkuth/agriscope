<?php

namespace Modules\Inspections\Actions;

use App\Actions\InspectionCatalog;
use App\Actions\ReportingCalendar;
use App\Models\Organization;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class InspectionWorkbookTemplate
{
    public const LOOKUP_SHEET = 'Growers';

    /** @param list<string> $sampleCodes */
    public function write(Organization $organization, string $destination, int $year, int $week, array $sampleCodes = []): void
    {
        $farms = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')
            ->whereHas('grower')->with('grower:id,name')->orderByRaw('COALESCE(box_farm_code, code)')
            ->get(['grower_id', 'code', 'box_farm_code']);
        $growers = [];
        foreach ($farms as $farm) {
            $code = $farm->box_farm_code ?? $farm->code;
            if (! preg_match('/^[0-9]{3}$/D', $code)) {
                continue;
            }
            $growers[$code] = $farm->grower->name;
        }
        $options = InspectionCatalog::options($organization);
        $book = $this->build($growers, (new ReportingCalendar($year))->week($week)->start, $organization->isPublicDemo(), $options);
        try {
            if ($organization->isPublicDemo()) {
                InspectionDemoWorkbook::prepare($book);
                foreach ($sampleCodes as $index => $code) {
                    $row = 5 + $index;
                    $sheet = $book->getSheet(0);
                    $sheet->setCellValueExplicit("A{$row}", array_rand($options), DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit("C{$row}", $code, DataType::TYPE_STRING);
                    $sheet->setCellValue("L{$row}", random_int(175, 190) / 10);
                    $sheet->setCellValue("Q{$row}", random_int(11, 16) / 10);
                    $sheet->setCellValue("T{$row}", random_int(12, 20));
                    if ($index > 0) {
                        $sheet->setCellValue("V{$row}", $index === 1 ? 'NB' : 'NS');
                        $sheet->setCellValue("W{$row}", random_int(1, 3));
                    }
                }
            }
            (new Xlsx($book))->setPreCalculateFormulas(false)->save($destination);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    /** @param array<int|string,string> $growers
     * @param  array<string,array{id:int,hand_code:string,brand:string,consignee:string,market:string}>  $options
     */
    private function build(array $growers, DateTimeImmutable $monday, bool $demo, array $options): Spreadsheet
    {
        $reader = IOFactory::createReader('Xlsx');
        if ($demo) {
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= InspectionDemoWorkbook::LAST_ROW;
                }
            });
        }
        $book = $reader->load(__DIR__.'/../../resources/templates/pre-departure-v2.xlsx');
        $inspection = $book->getSheet(0);
        $inspection->setTitle('Pre-departure');
        $inspection->setCellValue('B1', 'ISO week');
        $inspection->setCellValue('C1', $monday->format('o-\WW'));
        $inspection->getStyle('C1')->getNumberFormat()->setFormatCode('0');
        $inspection->getStyle('B1:C1')->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $lookup = $book->createSheet()->setTitle(self::LOOKUP_SHEET);
        $lookup->fromArray([['Box farm code', 'Grower name']]);
        $last = 1;
        foreach ($growers as $code => $grower) {
            $last++;
            $lookup->setCellValueExplicit("A{$last}", (string) $code, DataType::TYPE_STRING);
            $lookup->setCellValueExplicit("B{$last}", $grower, DataType::TYPE_STRING);
        }
        $lookup->getStyle('A1:B1')->getFont()->setBold(true);
        $lookup->getColumnDimension('A')->setWidth(18);
        $lookup->getColumnDimension('B')->setAutoSize(true);
        $lookup->freezePane('A2');
        $lookup->getProtection()->setSheet(true);
        $limit = max(2, $last);
        $end = $demo ? InspectionDemoWorkbook::LAST_ROW : $inspection->getHighestRow();
        $lookup->fromArray([['Product selection', 'Hand code', 'Brand', 'Consignee', 'Market']], null, 'D1');
        $lookupRow = 1;
        foreach ($options as $label => $option) {
            $lookupRow++;
            foreach (['D' => $label, 'E' => $option['hand_code'], 'F' => $option['brand'], 'G' => $option['consignee'], 'H' => $option['market']] as $letter => $value) {
                $lookup->setCellValueExplicit($letter.$lookupRow, $value, DataType::TYPE_STRING);
            }
        }
        $lookupEnd = max(2, $lookupRow);
        $book->addNamedRange(new NamedRange('InspectionProducts', $lookup, '$D$2:$D$'.$lookupEnd));
        $inspection->setCellValue('A2', 'Product selection');
        $inspection->getColumnDimension('A')->setWidth(64);
        $validation = (new DataValidation)->setType(DataValidation::TYPE_LIST)->setShowDropDown(true)->setShowErrorMessage(true)->setErrorStyle(DataValidation::STYLE_STOP)->setError('Choose a product from the list.')->setFormula1('InspectionProducts');
        $inspection->setDataValidation("A5:A{$end}", $validation);
        $inspection->getStyle("A5:A{$end}")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $inspection->getStyle("M5:P{$end}")->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        for ($row = 5; $row <= $end; $row++) {
            foreach (['M' => 2, 'N' => 3, 'O' => 4, 'P' => 5] as $letter => $index) {
                $inspection->setCellValue($letter.$row, sprintf('=IF(A%1$d="","",IFERROR(VLOOKUP(A%1$d,Growers!$D$2:$H$%2$d,%3$d,FALSE),"Check selection"))', $row, $lookupEnd, $index));
            }
            $date = sprintf('DATE(%s,%s,%s)+VALUE(MID(C%d,10,1))-1', $monday->format('Y'), $monday->format('n'), $monday->format('j'), $row);
            $inspection->setCellValue("B{$row}", sprintf('=IF(C%1$d="","",IFERROR(IF(AND(VALUE(MID(C%1$d,10,1))>=1,VALUE(MID(C%1$d,10,1))<=7,TEXT(%2$s,"mmdd")=MID(C%1$d,6,4)),%2$s,"Check boxcode"),"Check boxcode"))', $row, $date));
            $inspection->setCellValue("E{$row}", sprintf('=IF(D%1$d="","",IFERROR(VLOOKUP(D%1$d,Growers!$A$2:$B$%2$d,2,FALSE),"Unknown farm code"))', $row, $limit));
        }
        $inspection->getStyle("B5:B{$end}")->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $inspection->getStyle("B5:B{$end}")->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $inspection->getStyle("E5:E{$end}")->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $book->setActiveSheetIndex(0);

        return $book;
    }
}
