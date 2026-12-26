<?php

namespace Modules\Production\Actions;

use App\Actions\ProductionSample;
use App\Actions\WorkbookArchive;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\ProductSpecification;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class WeeklyProductionWorkbook
{
    private const MAX_ROWS = 1001;

    private const MAX_COLUMNS = 251;

    private const MAX_CELLS = 10000;

    private const PROPERTY = 'AgriScopeProductionV1';

    public function write(Organization $organization, string $week, bool $sample, string $destination): void
    {
        $catalog = $this->catalog($organization);
        [$year,$weekNumber] = array_map('intval', explode('-W', $week));
        $saved = $sample ? ProductionSample::recorded($organization, $year, $weekNumber) : [];
        $productIds = array_column($catalog['products'], 'id');
        $remaining = 10;
        $priority = collect($catalog['farms'])->shuffle()->sortBy(fn ($farm) => count(array_filter($saved[$farm['id']] ?? [], fn ($row) => $row->estimated_boxes !== null)))->pluck('id')->take($remaining)->flip();
        $book = new Spreadsheet;
        try {
            $book->getProperties()->setCustomProperty(self::PROPERTY, Crypt::encryptString($this->context($organization, $week, $catalog)));
            $sheet = $book->getActiveSheet()->setTitle('Weekly Production Estimate');
            $sheet->setCellValueExplicit('A1', $this->heading($week), DataType::TYPE_STRING);
            foreach ($catalog['products'] as $index => $product) {
                $sheet->setCellValueExplicit([$index + 2, 1], $product['label'], DataType::TYPE_STRING);
            }
            $availableCells = 0;
            foreach ($catalog['farms'] as $index => $farm) {
                $sheet->setCellValueExplicit([1, $index + 2], $farm['label'], DataType::TYPE_STRING);
                if (! $sample || ! $priority->has($farm['id'])) {
                    continue;
                }
                $recorded = $saved[$farm['id']] ?? [];
                $candidates = array_values(array_diff($productIds, array_keys(array_filter($recorded, fn ($row) => $row->estimated_boxes !== null))));
                $targets = ProductionSample::estimates($candidates);
                if (! $targets) {
                    $eligible = array_values(array_intersect($productIds, array_keys($recorded)));
                    if (! $eligible) {
                        continue;
                    }
                    $id = $eligible[array_rand($eligible)];
                    $before = (int) $recorded[$id]->estimated_boxes;
                    $targets[$id] = (string) ($before >= 1000 ? $before - 10 : $before + 10);
                }
                foreach ($catalog['products'] as $column => $product) {
                    if (isset($targets[$product['id']])) {
                        $sheet->setCellValue([$column + 2, $index + 2], (int) $targets[$product['id']]);
                        $availableCells++;
                    }
                }
            }
            if ($sample && $availableCells === 0) {
                throw ValidationException::withMessages(['sample' => "There are no eligible estimates for {$week}."]);
            }
            $lastColumn = Coordinate::stringFromColumnIndex(count($catalog['products']) + 1);
            $lastRow = count($catalog['farms']) + 1;
            $sheet->getColumnDimension('A')->setWidth(30);
            $sheet->getDefaultColumnDimension()->setWidth(24);
            $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true);
            $sheet->getStyle('A1:'.$lastColumn.'1')->getAlignment()->setWrapText(true);
            $sheet->getRowDimension(1)->setRowHeight(42);
            $sheet->freezePane('B2');
            if (! $sample) {
                $sheet->getStyle('B2:'.$lastColumn.$lastRow)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
            }
            $sheet->getProtection()->setSheet(true)->setPassword(bin2hex(random_bytes(16)));
            if ($sample) {
                $sheet->getProtection()->setSelectLockedCells(true);
            }
            (new Xlsx($book))->setPreCalculateFormulas(false)->save($destination);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    /** @return array<int, array<int, string>> */
    public function read(Organization $organization, string $week, string $path): array
    {
        $catalog = $this->catalog($organization);
        (new WorkbookArchive)->check($path, self::MAX_ROWS, self::MAX_COLUMNS, 'Use ordered worksheet rows within the production template limits.');
        try {
            $reader = new Reader;
            $sheets = $reader->listWorksheetInfo($path);
            if (count($sheets) !== 1 || $sheets[0]['totalRows'] > self::MAX_ROWS || $sheets[0]['totalColumns'] > self::MAX_COLUMNS) {
                $this->reject('Use a single production worksheet within the template limits.');
            }

            $book = $reader->setReadEmptyCells(false)->load($path);
            $signed = $book->getProperties()->getCustomPropertyValue(self::PROPERTY);
            if (! is_string($signed) || Crypt::decryptString($signed) !== $this->context($organization, $week, $catalog)) {
                $this->reject('Download a fresh template for this organization, reporting week, and catalog.');
            }
            $sheet = $book->getSheet(0);
            if ($sheet->getCell('A1')->getValue() !== $this->heading($week)) {
                $this->reject('Restore the original header in A1.');
            }
            $errors = [];
            foreach ($catalog['farms'] as $index => $farm) {
                $address = 'A'.($index + 2);
                if ($sheet->getCell($address)->getValue() !== $farm['label']) {
                    $errors[] = "{$address}: Restore the original farm row.";
                }
            }
            foreach ($catalog['products'] as $index => $product) {
                $address = Coordinate::stringFromColumnIndex($index + 2).'1';
                if ($sheet->getCell($address)->getValue() !== $product['label']) {
                    $errors[] = "{$address}: Restore the original product column.";
                }
            }
            $quantities = [];
            foreach ($sheet->getCoordinates(false) as $address) {
                [$column, $row] = Coordinate::indexesFromString($address);
                $cell = $sheet->getCell($address);
                $value = $cell->getValue();
                if ($value === null || $value === '' || $address === 'A1') {
                    continue;
                }
                if ($row > count($catalog['farms']) + 1 || $column > count($catalog['products']) + 1) {
                    $errors[] = "{$address}: This cell is outside the original template.";

                    continue;
                }
                if ($column === 1 || $row === 1) {
                    continue;
                }
                if (($cell->getDataType() !== DataType::TYPE_NUMERIC && ! is_string($value))
                    || $cell->isFormula() || ! is_scalar($value)
                    || preg_match('/^\d{1,15}$/D', (string) $value) !== 1) {
                    $errors[] = "{$address}: Enter a non-negative whole number of boxes or leave the cell blank.";

                    continue;
                }
                $farm = $catalog['farms'][$row - 2]['id'] ?? null;
                $product = $catalog['products'][$column - 2]['id'] ?? null;
                if ($farm === null || $product === null) {
                    $this->reject("{$address}: This cell does not match an eligible farm and product.");
                }
                $quantities[$farm][$product] = (string) (int) $value;
            }
            if ($errors !== []) {
                $messages = [];
                foreach (array_slice($errors, 0, 20) as $index => $error) {
                    $messages['workbook.'.$index] = $error;
                }
                if (count($errors) > 20) {
                    $messages['workbook.remaining'] = 'Showing the first 20 workbook errors.';
                }
                throw ValidationException::withMessages($messages);
            }

            ksort($quantities);

            return $quantities;
        } catch (DecryptException|SpreadsheetException|\ErrorException|\ValueError) {
            $this->reject('Use a readable production workbook downloaded from AgriScope.');
        } finally {
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
        }
    }

    /** @return array{farms:list<array{id:int,label:string}>,products:list<array{id:int,label:string}>} */
    private function catalog(Organization $organization): array
    {
        $farms = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')->orderBy('id')
            ->limit(self::MAX_ROWS)->get(['id', 'name', 'code']);
        $products = $organization->productSpecifications()->where('enabled', true)->orderBy('id')
            ->limit(self::MAX_COLUMNS)->get();
        if ($farms->isEmpty() || $products->isEmpty()) {
            $this->reject('Add an active farm and an enabled product specification before using a production workbook.');
        }
        if ($farms->count() >= self::MAX_ROWS || $products->count() >= self::MAX_COLUMNS || $farms->count() * $products->count() > self::MAX_CELLS) {
            $this->reject('This catalog exceeds the production workbook limit of 1,000 farms, 250 products, or 10,000 quantity cells.');
        }

        return [
            'farms' => array_values($farms->map(fn (OperationalSite $farm): array => [
                'id' => $farm->id, 'label' => $farm->code.' · '.$farm->name,
            ])->all()),
            'products' => array_values($products->map(fn (ProductSpecification $product): array => [
                'id' => $product->id,
                'label' => sprintf('%s · %s %d · %s kg · Grade %s (#%d)', $product->brand, $product->pack_type, $product->packs_per_box, (float) $product->nominal_box_weight_kg, $product->grade, $product->id),
            ])->all()),
        ];
    }

    /** @param array{farms:list<array{id:int,label:string}>,products:list<array{id:int,label:string}>} $catalog */
    private function context(Organization $organization, string $week, array $catalog): string
    {
        $context = [$organization->id, $week, $catalog, ProductionQuantity::Estimate->value];

        return hash('sha256', json_encode($context, JSON_THROW_ON_ERROR));
    }

    private function heading(string $week): string
    {
        return 'Farm · Estimated boxes · '.$week;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['workbook' => $message]);
    }
}
