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
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class InspectionWorkbookTemplate
{
    public const LOOKUP_SHEET = 'Growers';

    /** @param list<string> $sampleCodes */
    public function write(Organization $organization, string $destination, int $year, int $week, array $sampleCodes = []): void
    {
        $farms = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')
            ->orderByRaw('COALESCE(box_farm_code, code)')
            ->get(['name', 'code', 'box_farm_code']);
        $farmNames = [];
        foreach ($farms as $farm) {
            $code = $farm->box_farm_code ?? $farm->code;
            if (! preg_match('/^[0-9]{3}$/D', $code)) {
                continue;
            }
            $farmNames[$code] = $farm->name;
        }
        $options = InspectionCatalog::options($organization);
        $compact = $organization->isPublicDemo() || $sampleCodes !== [];
        $book = $this->build($farmNames, (new ReportingCalendar($year))->week($week)->start, $compact, $options);
        try {
            if ($compact) {
                InspectionDemoWorkbook::prepare($book);
                if ($sampleCodes !== []) {
                    $handCounts = InspectionDemoWorkbook::handCounts($options);
                    abort_if($handCounts === [], 422, 'An enabled Class A product is required for the sample workbook.');
                    $products = InspectionDemoWorkbook::sampleProducts($organization, $options, $handCounts, count($sampleCodes));
                    InspectionDemoWorkbook::fillSamples($book->getSheet(0), $sampleCodes, $handCounts, $products, $options);
                }
            }
            $book->getSheet(0)->freezePane('C5')->setSelectedCells('A1');
            (new Xlsx($book))->setPreCalculateFormulas(false)->save($destination);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    /** @param array<int|string,string> $farmNames
     * @param  array<string,array{id:int,customer_id:int,hand_code:string,brand:string,consignee:string,market:string}>  $options
     */
    private function build(array $farmNames, DateTimeImmutable $monday, bool $compact, array $options): Spreadsheet
    {
        $reader = IOFactory::createReader('Xlsx');
        if ($compact) {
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
        $inspection->setCellValue('B1', 'Week');
        $inspection->setCellValue('C1', $monday->format('o-\WW'));
        $inspection->getStyle('C1')->getNumberFormat()->setFormatCode('0');
        $inspection->getStyle('B1:C1')->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $lookup = $book->createSheet()->setTitle(self::LOOKUP_SHEET)->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $lookup->fromArray([['Box farm code', 'Farm name']]);
        $last = 1;
        foreach ($farmNames as $code => $farmName) {
            $last++;
            $lookup->setCellValueExplicit("A{$last}", (string) $code, DataType::TYPE_STRING);
            $lookup->setCellValueExplicit("B{$last}", $farmName, DataType::TYPE_STRING);
        }
        $lookup->getStyle('A1:B1')->getFont()->setBold(true);
        $lookup->getColumnDimension('A')->setWidth(18);
        $lookup->getColumnDimension('B')->setAutoSize(true);
        $lookup->freezePane('A2');
        $lookup->getProtection()->setSheet(true);
        $limit = max(2, $last);
        $end = $compact ? InspectionDemoWorkbook::LAST_ROW : $inspection->getHighestRow();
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
        $inspection->setCellValue('E2', 'Farm Name');
        $inspection->getColumnDimension('A')->setWidth(64);
        $validation = (new DataValidation)->setType(DataValidation::TYPE_LIST)->setShowDropDown(true)->setShowErrorMessage(true)->setErrorStyle(DataValidation::STYLE_STOP)->setError('Choose a product from the list.')->setFormula1('InspectionProducts');
        $inspection->setDataValidation("A5:A{$end}", $validation);
        $inspection->getStyle("A5:A{$end}")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $inspection->getStyle("M5:P{$end}")->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        for ($row = 5; $row <= $end; $row++) {
            foreach (['M' => 2, 'N' => 3, 'O' => 4, 'P' => 5] as $letter => $index) {
                $inspection->setCellValue($letter.$row, sprintf('=IF(A%1$d="","",IFERROR(VLOOKUP(A%1$d,Growers!$D$2:$H$%2$d,%3$d,FALSE),"Check selection"))', $row, $lookupEnd, $index));
            }
            $date = sprintf('DATE(%s,%s,%s)+VALUE(MID(B%d,10,1))-1', $monday->format('Y'), $monday->format('n'), $monday->format('j'), $row);
            $inspection->setCellValue("C{$row}", sprintf('=IF(B%1$d="","",IFERROR(IF(AND(VALUE(MID(B%1$d,10,1))>=1,VALUE(MID(B%1$d,10,1))<=7,TEXT(%2$s,"mmdd")=MID(B%1$d,6,4)),%2$s,"Check boxcode"),"Check boxcode"))', $row, $date));
            $box = "TRIM(B{$row})";
            $farm = "MID({$box},3,3)";
            $time = "LEFT({$box},2)";
            $day = "MID({$box},10,1)";
            $inspection->setCellValue("D{$row}", "=IF({$box}=\"\",\"\",IFERROR(IF(AND(LEN({$box})>=10,{$farm}=TEXT(--{$farm},\"000\")),{$farm},\"Check boxcode\"),\"Check boxcode\"))");
            $inspection->setCellValue("G{$row}", "=IF({$box}=\"\",\"\",IFERROR(IF(AND(LEN({$box})>=10,{$time}=TEXT(--{$time},\"00\"),--{$time}>=4,--{$time}<=11),{$time},\"Check boxcode\"),\"Check boxcode\"))");
            $inspection->setCellValue("H{$row}", "=IF({$box}=\"\",\"\",IFERROR(IF(AND(LEN({$box})>=10,{$day}=TEXT(--{$day},\"0\"),--{$day}>=1,--{$day}<=7),--{$day},\"Check boxcode\"),\"Check boxcode\"))");
            $inspection->setCellValue("E{$row}", sprintf('=IF(D%1$d="","",IFERROR(VLOOKUP(D%1$d,Growers!$A$2:$B$%2$d,2,FALSE),"Unknown farm code"))', $row, $limit));
        }
        $inspection->getStyle("B5:B{$end}")->getNumberFormat()->setFormatCode('@');
        $inspection->getStyle("C5:C{$end}")->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $inspection->getStyle("C5:C{$end}")->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $inspection->getStyle("E5:F{$end}")->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $book->setActiveSheetIndex(0);

        return $book;
    }
}
