<?php

namespace App\Actions;

use App\Models\Organization;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class PreviewProductionLines
{
    /**
     * Preview decoded lines from one farm upload. The workbook reader supplies text
     * codes, ISO date strings and all business fields, keyed by worksheet row number.
     *
     * @param  iterable<int, array<string, string|null>>  $lines
     * @return array{groups: list<array{rows: list<int>, produced_boxes: int|null, specification: array{id: int, code: string, description: string, grade: string, pack_type: string|null, packs_per_box: int|null}, facility: array{id: int, code: string, name: string}, farm: array{id: int, code: string, name: string}}>, errors: array<int, array<string, string>>, duplicates: list<list<int>>, can_confirm: bool}
     */
    public function handle(Organization $organization, iterable $lines, int $isoYear, int $week, int $farmId): array
    {
        $range = (new ReportingCalendar($isoYear))->week($week);
        $lines = collect($lines);
        $catalog = [];
        foreach ($lines->pluck('item_number')->filter(fn (?string $code): bool => $code !== null && $code !== '')->uniqueStrict()->chunk(500) as $codes) {
            $items = $organization->productSpecifications()->where('enabled', true)->whereIn('code', $codes)->get(['id', 'code', 'description', 'grade', 'pack_type', 'packs_per_box']);
            foreach ($items as $item) {
                $catalog[$item->code] = ['id' => $item->id, 'code' => $item->code, 'description' => $item->description, 'grade' => $item->grade, 'pack_type' => $item->pack_type, 'packs_per_box' => $item->packs_per_box];
            }
        }
        $facilities = [];
        foreach ($lines->pluck('packing_house_code')->filter(fn (?string $code): bool => $code !== null && $code !== '')->uniqueStrict()->chunk(500) as $codes) {
            $assignments = DB::table('farm_facility_assignments as a')
                ->join('operational_sites as farm', 'farm.id', '=', 'a.farm_id')
                ->join('operational_sites as facility', 'facility.id', '=', 'a.facility_id')
                ->whereNull('farm.archived_at')->whereNull('facility.archived_at')
                ->where('a.organization_id', $organization->id)->whereIn('a.packing_house_code', $codes)
                ->get(['a.packing_house_code', 'a.production_ph_code', 'a.farm_id', 'a.facility_id',
                    'farm.code as farm_code', 'farm.name as farm_name', 'facility.code as facility_code', 'facility.name as facility_name']);
            foreach ($assignments as $assignment) {
                $facilities[$assignment->packing_house_code][$assignment->production_ph_code][] = $assignment;
            }
        }

        $errors = [];
        $grouped = [];

        foreach ($lines as $row => $fields) {
            $date = $fields['posting_date'] ?? '';
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $range->start->getTimezone());
            if (! $parsed || $parsed->format('Y-m-d') !== $date || $parsed < $range->start || $parsed >= $range->endExclusive) {
                $errors[$row]['posting_date'] = sprintf('Posting date "%s" must be within %s through %s.', $date, $range->start->format('Y-m-d'), $range->lastDay()->format('Y-m-d'));
            }

            foreach (['item_number', 'packing_house_code', 'production_ph_code'] as $field) {
                if (trim($fields[$field] ?? '') === '') {
                    $errors[$row][$field] = 'A code is required.';
                }
            }

            $matches = $facilities[$fields['packing_house_code'] ?? ''][$fields['production_ph_code'] ?? ''] ?? [];
            $assignment = $matches[0] ?? null;
            $facilityError = match (true) {
                isset($errors[$row]['packing_house_code']), isset($errors[$row]['production_ph_code']) => 'Enter both facility codes',
                $assignment === null => 'Unknown facility code pair',
                count($matches) > 1 => 'This code pair matches multiple farm–facility assignments',
                $assignment->farm_id !== $farmId => 'The facility belongs to a different farm',
                default => null,
            };
            if ($facilityError !== null) {
                $errors[$row]['packing_house_code'] = $errors[$row]['production_ph_code'] = $facilityError.'. Check columns O and Q.';
            }

            $itemCode = $fields['item_number'] ?? '';
            if (! isset($errors[$row]['item_number']) && ! isset($catalog[$itemCode])) {
                $errors[$row]['item_number'] = 'Item number is unknown or disabled in this organization’s specification catalog.';
            }

            $quantity = trim($fields['quantity'] ?? '');
            $boxes = null;
            if ($quantity !== '') {
                $digits = ltrim($quantity, '0');
                $boxes = filter_var($digits === '' ? '0' : $digits, FILTER_VALIDATE_INT);
                if (! ctype_digit($quantity) || $boxes === false) {
                    $errors[$row]['quantity'] = 'Enter a nonnegative whole number of boxes.';

                    continue;
                }
            }

            if (isset($errors[$row]) || $assignment === null) {
                continue;
            }

            unset($fields['#'], $fields['quantity']);
            ksort($fields);
            $key = json_encode($fields, JSON_THROW_ON_ERROR);
            $grouped[$key]['facility'] = ['id' => $assignment->facility_id, 'code' => $assignment->facility_code, 'name' => $assignment->facility_name];
            $grouped[$key]['farm'] = ['id' => $assignment->farm_id, 'code' => $assignment->farm_code, 'name' => $assignment->farm_name];
            $grouped[$key]['specification'] = $catalog[$itemCode];
            $grouped[$key]['quantities'][$boxes === null ? 'blank' : $boxes][] = $row;
        }

        $groups = [];
        $duplicates = [];
        foreach ($grouped as $group) {
            $rows = [];
            $total = null;
            $needsReview = false;
            $overflow = false;
            foreach ($group['quantities'] as $quantity => $matchingRows) {
                array_push($rows, ...$matchingRows);
                if (count($matchingRows) > 1) {
                    $duplicates[] = $matchingRows;
                    $needsReview = true;
                }
                if (is_int($quantity)) {
                    if ($quantity > PHP_INT_MAX - ($total ?? 0)) {
                        $overflow = true;
                    } else {
                        $total = ($total ?? 0) + $quantity;
                    }
                }
            }

            if (! $needsReview) {
                if ($overflow) {
                    foreach ($rows as $row) {
                        $errors[$row]['quantity'] = 'Combined box count exceeds the supported whole-number range.';
                    }
                } else {
                    $groups[] = ['rows' => $rows, 'produced_boxes' => $total, 'specification' => $group['specification'], 'facility' => $group['facility'], 'farm' => $group['farm']];
                }
            }
        }

        return ['groups' => $groups, 'errors' => $errors, 'duplicates' => $duplicates, 'can_confirm' => $groups !== [] && $errors === [] && $duplicates === []];
    }
}
