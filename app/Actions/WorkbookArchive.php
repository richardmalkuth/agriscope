<?php

namespace App\Actions;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use XMLReader;
use ZipArchive;

final class WorkbookArchive
{
    public function check(string $path, int $maxRows, int $maxColumns, string $limitMessage): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->reject('Select a readable .xlsx workbook.');
        }
        try {
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $part = $zip->statIndex($i);
                if ($part === false) {
                    $this->reject('The workbook archive could not be read.');
                }
                $total += $part['size'];
                $worksheet = preg_match('~^xl/worksheets/[^/]+\.xml$~D', $part['name']) === 1;
                $limit = $worksheet ? 8 * 1024 * 1024 : 1024 * 1024;
                if ($part['size'] > $limit || $total > 16 * 1024 * 1024) {
                    $this->reject('The uncompressed workbook exceeds the preview size limit.');
                }
                if ($worksheet) {
                    $xml = $zip->getFromIndex($i);
                    if ($xml === false || $xml === '') {
                        $this->reject('A worksheet is unreadable.');
                    }
                    $this->checkCoordinates($xml, $maxRows, $maxColumns, $limitMessage);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /** Reject duplicate cell addresses before a workbook loader can silently overwrite their values. */
    private function checkCoordinates(string $xml, int $maxRows, int $maxColumns, string $limitMessage): void
    {
        $reader = XMLReader::fromString($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $row = 0;
        $column = 0;
        try {
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    $this->reject('Unsupported workbook XML.');
                }
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== 'http://schemas.openxmlformats.org/spreadsheetml/2006/main') {
                    continue;
                }
                if ($reader->localName === 'row') {
                    $next = (int) $reader->getAttribute('r');
                    if ($next <= $row || $next > $maxRows) {
                        $this->reject($limitMessage);
                    }
                    $row = $next;
                    $column = 0;
                } elseif ($reader->localName === 'c') {
                    $address = $reader->getAttribute('r') ?? '';
                    if (! preg_match('/^([A-Z]{1,3})([1-9][0-9]*)$/D', $address, $match) || (int) $match[2] !== $row) {
                        $this->reject('A worksheet cell has an invalid position.');
                    }
                    $next = Coordinate::columnIndexFromString($match[1]);
                    if ($next <= $column || $next > $maxColumns) {
                        $this->reject('A worksheet cell repeats a column or falls outside the inspection template.');
                    }
                    $column = $next;
                }
            }
        } finally {
            $reader->close();
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['workbook' => $message]);
    }
}
