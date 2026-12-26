<?php

namespace Modules\Production\Actions;

use App\Actions\ProductionSample;
use App\Actions\WeeklyWorkbookWindow;
use App\Actions\WorkbookArchive;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** @phpstan-import-type Line from ProductionBatches
 * @phpstan-import-type Catalog from ProductionBatches */
final class ActualProductionWorkbook
{
    private const HEADERS = ['Production Date', 'Batch DR No.', 'Farm Code', 'Packing Facility', 'Product Specification', 'Quantity'];

    private const PROPERTY = 'AgriScopeReceiptsV1';

    public function __construct(private ProductionBatches $batches) {}

    /** @param Catalog $catalog */
    private function context(Organization $org, string $week, array $catalog): string
    {
        return hash('sha256', json_encode([$org->id, $week, $catalog], JSON_THROW_ON_ERROR));
    }

    private function lookup(int $row): string
    {
        return '=IFERROR(VLOOKUP(C'.$row.',Farms!$A$2:$C$1001,3,FALSE),"")';
    }

    public function write(Organization $org, string $week, bool $sample, string $path): void
    {
        $catalog = $this->batches->catalog($org);
        $book = new Spreadsheet;
        try {
            $book->getProperties()->setCustomProperty(self::PROPERTY, Crypt::encryptString($this->context($org, $week, $catalog)));
            $main = $book->getActiveSheet()->setTitle('Actual Production');
            $main->fromArray(self::HEADERS);
            $products = $book->createSheet()->setTitle('Products');
            $products->setCellValue('A1', 'Product · Pack · Weight · Customer · Market');
            foreach (array_keys($catalog['products']) as $index => $label) {
                $products->setCellValueExplicit('A'.($index + 2), $label, DataType::TYPE_STRING);
            }
            $farms = $book->createSheet()->setTitle('Farms');
            $farms->fromArray(['Farm Code', 'Farm Name', 'Default facility', 'Assigned facilities', 'Facility codes']);
            $facilities = [];
            $i = 1;
            foreach ($catalog['farms'] as $code => $farm) {
                $i++;
                $codes = array_keys($farm['facilities']);
                $facilities += $farm['facilities'];
                foreach (['A' => (string) $code, 'B' => $farm['name'], 'C' => count($codes) === 1 ? (string) $codes[0] : '', 'D' => implode(', ', $codes)] as $col => $value) {
                    $farms->setCellValueExplicit($col.$i, $value, DataType::TYPE_STRING);
                }
            }
            foreach (array_keys($facilities) as $index => $code) {
                $farms->setCellValueExplicit('E'.($index + 2), (string) $code, DataType::TYPE_STRING);
            }
            if (max($i, $products->getHighestRow(), $farms->getHighestRow()) > 1001) {
                throw ValidationException::withMessages(['workbook' => 'The production reference list exceeds 1,000 rows.']);
            }
            foreach (['C' => ['FarmCodes', $farms, 'A', $i], 'D' => ['FacilityCodes', $farms, 'E', count($facilities) + 1], 'E' => ['ProductOptions', $products, 'A', $products->getHighestRow()]] as $col => [$name,$sheet,$letter,$last]) {
                $book->addNamedRange(new NamedRange($name, $sheet, '$'.$letter.'$2:$'.$letter.'$'.$last));
                $validation = (new DataValidation)->setType(DataValidation::TYPE_LIST)->setFormula1($name)->setShowDropDown(true)->setShowErrorMessage(true)->setError('Choose a value from the list.');
                $main->setDataValidation($col.'2:'.$col.'1001', $validation);
            }
            foreach ([[$main, [20, 21, 15, 24, 75, 15]], [$products, [90]], [$farms, [15, 36, 24, 48, 24]]] as [$sheet,$widths]) {
                foreach ($widths as $index => $width) {
                    $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
                }
                $sheet->freezePane('A2');
                $sheet->getRowDimension(1)->setRowHeight(24);
                $header = $sheet->getStyle('A1:'.$sheet->getHighestDataColumn().'1');
                $header->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                $header->getFill()->setFillType('solid')->getStartColor()->setRGB('146454');
                $sheet->getProtection()->setSheet(true)->setPassword(bin2hex(random_bytes(16)));
            }
            $main->getStyle('B2:C1001')->getNumberFormat()->setFormatCode('@');
            $main->getStyle('A2:A1001')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
            if (! $sample) {
                $main->getStyle('A2:F1001')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
                for ($row = 2; $row <= 1001; $row++) {
                    $main->setCellValue('D'.$row, $this->lookup($row));
                }
            } else {
                [$year,$number] = array_map('intval', explode('-W', $week));
                $date = CarbonImmutable::now(WeeklyWorkbookWindow::TIMEZONE)->setISODate($year, $number, 1);
                $date = $date->addDays(min(4, (int) CarbonImmutable::now(WeeklyWorkbookWindow::TIMEZONE)->format('N') - 1));
                $saved = ProductionSample::recorded($org, $year, $number);
                $counts = WeeklyProductionQuery::forYear($org, $year)->where('r.iso_week', $number)->whereNotNull('r.produced_boxes')->groupBy('r.farm_id')->selectRaw('r.farm_id,count(*) as n')->pluck('n', 'farm_id');
                $codes = collect(array_keys($catalog['farms']))->shuffle()->sortBy(fn ($code) => $counts->get($catalog['farms'][$code]['id'], 0))->values()->all();
                $row = 2;
                for ($i = 0; $row <= 11; $i++) {
                    $code = $codes[$i % count($codes)];
                    $facility = array_rand($catalog['farms'][$code]['facilities']);
                    $receipt = $date->format('y').'-'.random_int(10000000, 99999999);
                    $labels = array_keys($catalog['products']);
                    shuffle($labels);
                    $records = $saved[$catalog['farms'][$code]['id']] ?? [];
                    $labels = collect($labels)->sortBy(function ($label) use ($records, $catalog) {
                        $record = $records[$catalog['products'][$label]['product']] ?? null;

                        return ($record?->estimated_boxes > 0 ? 0 : 2) + (int) ($record?->produced_boxes !== null);
                    })->values()->all();
                    foreach (array_slice($labels, 0, min(2, 12 - $row)) as $label) {
                        foreach ([$date->toDateString(), $receipt, (string) $code, (string) $facility, $label] as $index => $value) {
                            $main->setCellValueExplicit([$index + 1, $row], $value, DataType::TYPE_STRING);
                        }
                        $main->setCellValue('F'.$row++, random_int(1, 100));
                    }
                }
            }
            (new Xlsx($book))->setPreCalculateFormulas(false)->save($path);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    /** @return array<int,Line> */
    public function read(Organization $org, string $week, string $path): array
    {
        (new WorkbookArchive)->check($path, 1001, 6, 'Use the original layout with up to 1,000 receipt lines.');
        try {
            $reader = new Reader;
            if ($reader->listWorksheetNames($path) !== ['Actual Production', 'Products', 'Farms']) {
                $this->reject('Use the original Actual Production, Products and Farms worksheets.');
            }
            $book = $reader->setReadEmptyCells(false)->load($path);
            $signed = $book->getProperties()->getCustomPropertyValue(self::PROPERTY);
            if (! is_string($signed) || Crypt::decryptString($signed) !== $this->context($org, $week, $this->batches->catalog($org))) {
                $this->reject('Download a fresh template for this organization, reporting week, and catalog.');
            }
            $sheet = $book->getSheet(0);
            if ($sheet->rangeToArray('A1:F1', null, false, false)[0] !== self::HEADERS) {
                $this->reject('Restore the original production headers.');
            }
            $lines = [];
            foreach ($sheet->rangeToArray('A2:F1001', null, false, false) as $index => $values) {
                $row = $index + 2;
                if ($values[3] === $this->lookup($row)) {
                    $values[3] = null;
                }
                foreach ($values as $i => $value) {
                    if ($value !== null && (! is_scalar($value) || is_bool($value) || str_starts_with((string) $value, '='))) {
                        $this->reject("Row {$row}: enter values only and keep the original facility lookup.");
                    }
                    $values[$i] = trim((string) $value);
                }
                if (implode('', $values) === '') {
                    continue;
                }
                [$date,$receipt,$farm,$facility,$product,$quantity] = $values;
                if (preg_match('/^\d{5}$/D', $date)) {
                    $date = Date::excelToDateTimeObject((int) $date)->format('Y-m-d');
                }
                $receipt = strtoupper($receipt);
                $lines[$row] = compact('date', 'receipt', 'farm', 'facility', 'product', 'quantity');
            }

            return $lines;
        } catch (DecryptException|SpreadsheetException|\ErrorException|\ValueError) {
            $this->reject('Choose a readable actual production workbook downloaded from AgriScope.');
        } finally {
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['workbook' => $message]);
    }
}
