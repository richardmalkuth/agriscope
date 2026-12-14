<?php

namespace Modules\Inspections\Actions;

use DateTimeImmutable;

final class InspectionSampleValidator
{
    public const HAND_COUNT = 12;

    public const HAND_WIDTH = 15;

    /** @var list<string> */
    private const DEFECTS = [
        'CRD', 'NB', 'NS', 'PB', 'PS', 'NI', 'MF', 'TB', 'KC', 'OS', 'OB', 'MS', 'WS',
        'CS', 'NLS', 'OLS', 'BZ', 'SPK', 'CB', 'SP', 'SC', 'OD', 'NT', 'SB', 'SS', 'FRK',
        'CE', 'FS', 'CH', 'MQ', 'WF', 'SF', 'UC', 'OC', 'UW', 'UBP', 'MB', 'MH', 'FR',
        'TFF', 'CHR', 'CHI', 'CHM', 'PSP', 'MUF', 'BNZ', 'FF', 'GLS', 'FRT', 'DD', 'UP',
        'SM', 'UB', 'SCR', 'OVI', 'AD', 'CHS', 'GS', 'CHD', 'SGRT', 'SI', 'SMK', 'BC',
    ];

    /** @param array<int,mixed> $cells
     * @param  array<string|int,int>  $catalog
     * @return array{errors:list<array{row:int,field:string,reason:string}>,unknownCode:bool}
     */
    public function validate(array $cells, int $row, int $year, int $week, int $packingYear, array $catalog): array
    {
        $errors = [];
        $unknownCode = false;
        $error = static function (string $field, string $reason) use (&$errors, $row): void {
            $errors[] = compact('row', 'field', 'reason');
        };
        $box = trim((string) ($cells[2] ?? ''));
        if (! preg_match('/^[0-9]{10}[A-Za-z0-9-]?$/D', $box)) {
            $error('Boxcode', 'Enter the ten box-code digits, including the leading zero for time blocks 04–09.');
        } else {
            $time = (int) substr($box, 0, 2);
            if ($time < 4 || $time > 11) {
                $error('Timecode', 'Boxcode digits 1–2 must identify a time block from 04 through 11.');
            }
            if (! checkdate((int) substr($box, 5, 2), (int) substr($box, 7, 2), $packingYear)) {
                $error('Boxcode', "Digits 6–9 must give a valid packing month and day (MMDD) in {$packingYear}.");
            } else {
                $date = (new DateTimeImmutable)->setDate($packingYear, (int) substr($box, 5, 2), (int) substr($box, 7, 2));
                if ((int) $date->format('o') !== $year || (int) $date->format('W') !== $week) {
                    $error('Date', "The box packing date must fall within ISO week {$week} of {$year}.");
                } elseif ($box[9] >= '1' && $box[9] <= '7' && $date->format('N') !== $box[9]) {
                    $error('Daycode', 'Boxcode digit 10 must match the weekday of the encoded packing date.');
                } elseif (($cells[1] ?? '') !== '' && $cells[1] !== $date->format('Y-m-d')) {
                    $error('Date', 'The inspection date must match the packing date encoded on the box.');
                }
            }
            if ($box[9] < '1' || $box[9] > '7') {
                $error('Daycode', 'Boxcode digit 10 must be 1 (Monday) through 7 (Sunday).');
            }
            $code = substr($box, 2, 3);
            if (! array_key_exists($code, $catalog)) {
                $unknownCode = true;
                $error('Phcode', "Farm code {$code} is missing from this organization’s catalog.");
            } elseif ($catalog[$code] === 0) {
                $error('Phcode', "Farm code {$code} is archived. Ask an administrator to review the farm.");
            } elseif ($catalog[$code] !== 1) {
                $error('Phcode', "Farm code {$code} matches multiple farms in this organization.");
            }
        }

        if (! is_numeric($cells[11] ?? null) || ! is_finite((float) $cells[11]) || (float) $cells[11] <= 0) {
            $error('Box Weight', 'Enter a positive weight in kilograms.');
        }
        $sampledHands = 0;
        for ($hand = 1; $hand <= self::HAND_COUNT; $hand++) {
            $start = 16 + self::HAND_WIDTH * ($hand - 1);
            $inputs = array_slice($cells, $start, self::HAND_WIDTH);
            unset($inputs[4]);
            if (! array_filter($inputs, static fn ($value): bool => $value !== null && $value !== '')) {
                continue;
            }
            $sampledHands++;
            $weight = $cells[$start] ?? null;
            if ($weight !== null && $weight !== '' && (! is_numeric($weight) || (float) $weight <= 0 || ! is_finite((float) $weight))) {
                $error("Hand {$hand} · weight", 'Enter a positive numeric hand weight.');
            }
            $fingers = $cells[$start + 3] ?? null;
            if (! ctype_digit((string) $fingers) || (int) $fingers < 1 || (float) $fingers > 2147483647) {
                $error("Hand {$hand} · fingers", 'Enter the number of fingers in this hand as a positive whole number.');
            }
            for ($slot = 0; $slot < 5; $slot++) {
                $column = $start + 5 + 2 * $slot;
                $defect = strtoupper(trim((string) ($cells[$column] ?? '')));
                $count = trim((string) ($cells[$column + 1] ?? ''));
                if ($defect === '' && $count === '') {
                    continue;
                }
                $field = 'Hand '.$hand.' · defect '.($slot + 1);
                if (! in_array($defect, self::DEFECTS, true)) {
                    $error($field, $defect === '' ? 'Enter the defect code for this count.' : "Unknown defect code {$defect}.");
                }
                if (! ctype_digit($count) || (int) $count < 1 || (int) $count > (int) $fingers) {
                    $error($field, 'Enter a positive whole count within the number of fingers in this hand.');
                } elseif ($defect === 'UW' && (int) $count !== (int) $fingers) {
                    $error($field, 'For UW, enter the number of fingers in the underweight hand.');
                }
            }
        }
        if ($sampledHands === 0) {
            $error('Hands', 'Enter at least one sampled hand.');
        }

        return compact('errors', 'unknownCode');
    }
}
