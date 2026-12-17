<?php

namespace Modules\Inspections\Actions;

use App\Actions\WorkbookArchive;
use DateTimeImmutable;
use ErrorException;
use Generator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Factories\ReaderFactory;
use Maatwebsite\Excel\Files\LocalTemporaryFile;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;

final class InspectionWorkbookReader
{
    /** @return Generator<int,list<string|null>> */
    public function rows(string $path): Generator
    {
        (new WorkbookArchive)->check($path, 5004, 340, 'Use ordered worksheet rows within the 5,000-sample preview limit.');
        try {
            $reader = ReaderFactory::make(null, new LocalTemporaryFile($path), Excel::XLSX);
            if (! $reader instanceof Xlsx || ! $reader->canRead($path)) {
                $this->reject('Select a readable .xlsx workbook.');
            }
            $info = $reader->listWorksheetInfo($path);
            if (count($info) !== 1 && ! (count($info) === 2 && $info[1]['worksheetName'] === InspectionWorkbookTemplate::LOOKUP_SHEET)) {
                $this->reject('The inspection workbook must contain one inspection worksheet and may include the Growers reference sheet.');
            }
            if ($info[0]['totalRows'] > 5004 || $info[0]['totalColumns'] > 340) {
                $this->reject('Use the inspection template within the 5,000-sample preview limit.');
            }
            $reader->setLoadSheetsOnly($info[0]['worksheetName']);
            $reader->setReadEmptyCells(false);
            $book = $reader->load($path);
            $sheet = $book->getSheet(0);
            $epoch = new DateTimeImmutable($book->getExcelCalendar() === Date::CALENDAR_MAC_1904 ? '1904-01-01' : '1899-12-30');
            $boxCodeFirst = strcasecmp(trim((string) $sheet->getCell('B2')->getValue()), 'Boxcode') === 0;
            $dateIndex = $boxCodeFirst ? 2 : 1;
            foreach ($sheet->getRowIterator() as $row) {
                $cells = [];
                foreach ($row->getCellIterator(iterateOnlyExistingCells: true) as $cell) {
                    $index = Coordinate::columnIndexFromString($cell->getColumn()) - 1;
                    $value = $cell->getValue();
                    if ($cell->isFormula()) {
                        $value = '[formula]';
                    } elseif ($index === $dateIndex && $row->getRowIndex() >= 5 && $cell->getDataType() === DataType::TYPE_NUMERIC && is_numeric($value) && $value >= 1 && $value < 2958466) {
                        $value = $epoch->modify('+'.(int) $value.' days')->format('Y-m-d');
                    } elseif ($value instanceof RichText) {
                        $value = $value->getPlainText();
                    }
                    $cells = array_pad($cells, $index, null);
                    $cells[] = $value === null ? null : trim((string) $value);
                }
                if ($boxCodeFirst && $row->getRowIndex() >= 2) {
                    $cells = array_pad($cells, 3, null);
                    [$cells[1], $cells[2]] = [$cells[2], $cells[1]];
                }
                yield $row->getRowIndex() => $cells;
            }
        } catch (SpreadsheetException|ErrorException|\ValueError $e) {
            $this->reject('The inspection workbook could not be read. Check the file and upload it again.');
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
