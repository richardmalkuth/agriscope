<?php

namespace Modules\Inspections\Actions;

use App\Actions\InspectionCatalog;
use App\Actions\ReportingCalendar;
use App\Models\Organization;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PreviewInspectionWorkbook
{
    private const HEADERS = ['Date', 'Boxcode', 'Phcode', 'Farm Name', 'Packer Code', 'Time Code', 'Day Code', 'Total no. of Fingers', 'No. of Fingers with Defects', 'Score', 'Box Weight', 'Hand Code', 'Brand', 'Consignee', 'Market'];

    public function __construct(private InspectionWorkbookReader $reader, private InspectionSampleValidator $validator) {}

    /** @param non-empty-list<string> $openWeeks */
    public function inferWeek(string $path, array $openWeeks): string
    {
        $reference = new DateTimeImmutable;
        $packingYears = [];
        foreach ($openWeeks as $week) {
            $monday = $reference->setISODate((int) substr($week, 0, 4), (int) substr($week, 6));
            $packingYears[] = (int) $monday->format('Y');
            $packingYears[] = (int) $monday->modify('+6 days')->format('Y');
        }
        $packingYears = array_unique($packingYears);
        $templateWeek = null;
        $legacyPackingYear = null;
        foreach ($this->reader->rows($path) as $number => $cells) {
            if ($number === 1) {
                $label = $cells[1] ?? '';
                $value = $cells[2] ?? '';
                if (in_array($label, ['Week', 'ISO week'], true) && preg_match('/^([0-9]{4})-W(0[1-9]|[1-4][0-9]|5[0-3])$/D', $value, $match) && (int) $match[1] > 0) {
                    $templateWeek = $reference->setISODate((int) $match[1], (int) $match[2]);
                } elseif ($label === 'Packing year' && preg_match('/^[1-9][0-9]{3}$/D', $value)) {
                    $legacyPackingYear = (int) $value;
                }
            }
            $code = $cells[2] ?? '';
            if ($number < 5 || ! preg_match('/^[0-9]{9}[1-7][0-9]?$/D', $code)) {
                continue;
            }

            $encodedDate = substr($code, 5, 5);
            $month = (int) substr($encodedDate, 0, 2);
            $day = (int) substr($encodedDate, 2, 2);
            $enteredDate = $cells[1] ?? '';
            if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $enteredDate)) {
                $date = $reference->setDate((int) substr($enteredDate, 0, 4), $month, $day);
                if ($date->format('Y-m-d') === $enteredDate && $date->format('mdN') === $encodedDate) {
                    return $date->format('o-\WW');
                }
            }

            $years = $packingYears;
            if ($templateWeek !== null) {
                $years = [(int) $templateWeek->format('Y')];
                // A box can fall on the other side of New Year from the template's Monday.
                $templateMonth = (int) $templateWeek->format('m');
                if ($templateMonth === 12 && $month === 1) {
                    $years[] = $years[0] + 1;
                } elseif ($templateMonth === 1 && $month === 12) {
                    $years[] = $years[0] - 1;
                }
            } elseif ($legacyPackingYear !== null) {
                $years = [$legacyPackingYear];
            }
            $matches = [];
            foreach ($years as $year) {
                $date = $reference->setDate($year, $month, $day);
                if ($date->format('mdN') === $encodedDate) {
                    $matches[] = $date->format('o-\WW');
                }
            }
            if (count($matches) === 1) {
                return $matches[0];
            }
            if (count($matches) > 1) {
                throw ValidationException::withMessages(['workbook' => "The packing year for box {$code} is ambiguous. Use a dated workbook template."]);
            }
        }

        // Let row validation explain missing or invalid dates and box codes.
        return $openWeeks[0];
    }

    /** @return array{ready:bool,samples:int,errors:list<array{row:int,field:string,reason:string,submissionId?:int}>,unknownCode:bool,boxes:list<array<string,mixed>>} */
    public function handle(string $path, Organization $organization, int $year, int $week, bool $generated = false): array
    {
        $farms = $organization->operationalSites()->withTrashed()->whereRelation('type', 'name', 'Farm')->with('grower:id,name')->get(['id', 'grower_id', 'name', 'code', 'box_farm_code', 'archived_at']);
        $catalog = [];
        foreach ($farms as $farm) {
            $code = $farm->box_farm_code ?? $farm->code;
            $catalog[$code] = ($catalog[$code] ?? 0) + (int) ! $farm->trashed();
        }

        $result = $this->validateFile($path, $year, $week, $catalog, $organization->isPublicDemo() ? ($generated ? 104 : InspectionDemoWorkbook::LAST_ROW) : null);
        $options = InspectionCatalog::options($organization);
        $byCode = $farms->reject(fn ($farm) => $farm->trashed())->keyBy(fn ($farm) => $farm->box_farm_code ?? $farm->code);
        $existing = DB::table('inspection_boxes')->where('organization_id', $organization->id)
            ->whereIn('box_code', array_column($result['boxes'], 'code'))->pluck('submission_id', 'box_code');
        foreach ($result['boxes'] as &$box) {
            $option = $options[$box['selection']] ?? null;
            if ($option === null) {
                $result['errors'][] = ['row' => $box['row'], 'field' => 'Product selection', 'reason' => 'Choose an enabled Class A product, consignee and market from this organization’s current template.'];
            } else {
                $box['customer_product_specification_id'] = $option['id'];
                foreach (['brand', 'hand_code', 'consignee', 'market'] as $field) {
                    $box[$field] = $option[$field];
                }
            }
            $farm = $byCode->get($box['farm_code']);
            $box['farm_id'] = $farm->id;
            $box['farm'] = $farm->name;
            $box['grower'] = $farm->grower?->name;
            if ($existing->has($box['code'])) {
                $result['errors'][] = ['row' => $box['row'], 'field' => 'Boxcode', 'reason' => "Box {$box['code']} was already inspected in this organization.", 'submissionId' => $existing->get($box['code'])];
            }
        }
        $result['ready'] = $result['ready'] && ! $result['errors'];

        return $result;
    }

    /**
     * @param  array<int|string,int>  $catalog
     * @return array{ready:bool,samples:int,errors:list<array{row:int,field:string,reason:string,submissionId?:int}>,unknownCode:bool,boxes:list<array<string,mixed>>}
     */
    public function validateFile(string $path, int $year, int $week, array $catalog, ?int $lastInputRow = null): array
    {
        $errors = [];
        $samples = 0;
        $unknownCode = false;
        $headers = $this->templateHeaders();
        $range = (new ReportingCalendar($year))->week($week);
        $lastDay = $range->lastDay();
        $seenSamples = [];
        $defectRules = InspectionDefects::activeCountingRules();
        $boxes = [];
        foreach ($this->reader->rows($path) as $number => $cells) {
            if ($number === 2) {
                if (($cells[3] ?? null) === 'PH Code') {
                    $cells[3] = 'Phcode';
                }
                if (($cells[4] ?? null) === 'Grower Name') {
                    $cells[4] = 'Farm Name';
                }
                if (($cells[11] ?? null) === 'Box Wgt. (kg.)') {
                    $cells[11] = 'Box Weight';
                }
            }
            if ($number < 5) {
                if (isset($headers[$number]) && array_filter($cells, static fn ($value): bool => $value !== null && $value !== '') !== $headers[$number]) {
                    $this->invalidLayout();
                }

                continue;
            }
            if ($lastInputRow !== null && $number > $lastInputRow && array_filter($cells, static fn ($value): bool => $value !== null && $value !== '')) {
                $errors[] = ['row' => $number, 'field' => 'Layout', 'reason' => "Demo samples must be entered in rows 5–{$lastInputRow}."];

                continue;
            }
            $computedPacker = ($cells[5] ?? null) === '[formula]';
            if ($computedPacker) {
                $cells[5] = null;
            }
            foreach ($cells as $index => $value) {
                if (($index === 1 && $value === '[formula]') || in_array($index, [3, 4, 6, 7, 8, 9, 10, 12, 13, 14, 15], true) || ($index >= 20 && $index < 196 && ($index - 20) % InspectionSampleValidator::HAND_WIDTH === 0)) {
                    $cells[$index] = null;
                }
            }
            if (! array_filter($cells, static fn ($value): bool => $value !== null && $value !== '')) {
                continue;
            }
            $samples++;
            if (array_filter(array_slice($cells, 197), static fn ($value): bool => $value !== null && $value !== '')) {
                $errors[] = ['row' => $number, 'field' => 'Layout', 'reason' => 'Sample data extends beyond the template columns.'];
            }
            $code = strtoupper(trim((string) ($cells[2] ?? '')));
            $packer = $code[10] ?? '';
            if (preg_match('/^[1-9]$/D', $packer) === 1) {
                $cells[5] = $packer;
            } elseif ($computedPacker && $code !== '') {
                $errors[] = ['row' => $number, 'field' => 'Packer Code', 'reason' => 'Digit 11 of the box code must be a packer code from 1 to 9.'];
            }
            if ($code !== '') {
                $seenSamples[$code][] = $number;
            }
            foreach ($cells as $index => $value) {
                if ($value === '[formula]') {
                    $errors[] = ['row' => $number, 'field' => 'Input column '.($index + 1), 'reason' => 'Enter a value in this input cell. Only calculated columns may contain formulas.'];
                }
            }
            $packingYear = (int) (substr($code, 5, 2) === $range->start->format('m') ? $range->start : $lastDay)->format('Y');
            $row = $this->validator->validate($cells, $number, $year, $week, $packingYear, $catalog, $defectRules);
            if (! $row['errors']) {
                $boxes[] = $this->sample($cells, $number, $code, $packingYear);
            }
            array_push($errors, ...$row['errors']);
            $unknownCode = $unknownCode || $row['unknownCode'];
        }
        foreach ($seenSamples as $boxCode => $rows) {
            if (count($rows) > 1) {
                foreach ($rows as $number) {
                    $errors[] = ['row' => $number, 'field' => 'Sample', 'reason' => "Box {$boxCode} appears in rows ".implode(', ', $rows).'.'];
                }
            }
        }
        if (! $samples) {
            $errors[] = ['row' => 0, 'field' => 'Workbook', 'reason' => 'Enter at least one sampled box in the inspection template.'];
        }

        return ['ready' => $samples > 0 && ! $errors, 'samples' => $samples, 'errors' => $errors, 'unknownCode' => $unknownCode, 'boxes' => $boxes];
    }

    /** @param array<int, string|null> $cells
     * @return array<string,mixed>
     */
    private function sample(array $cells, int $row, string $code, int $year): array
    {
        $hands = [];
        $defects = [];
        $fingers = 0;
        for ($hand = 0; $hand < InspectionSampleValidator::HAND_COUNT; $hand++) {
            $start = 16 + $hand * InspectionSampleValidator::HAND_WIDTH;
            if (empty($cells[$start + 3])) {
                continue;
            }
            $count = (int) $cells[$start + 3];
            $fingers += $count;
            $entries = [];
            for ($slot = 0; $slot < 5; $slot++) {
                $index = $start + 5 + 2 * $slot;
                if (empty($cells[$index])) {
                    continue;
                }
                $defect = strtoupper($cells[$index]);
                $quantity = (int) $cells[$index + 1];
                $entries[] = ['code' => $defect, 'count' => $quantity];
                $defects[$defect] = ($defects[$defect] ?? 0) + $quantity;
            }
            $hands[] = ['number' => $hand + 1, 'weight' => $cells[$start] ?? null, 'calibration' => $cells[$start + 1] ?? null,
                'length' => $cells[$start + 2] ?? null, 'fingers' => $count, 'defects' => $entries];
        }
        $occurrences = array_sum($defects);

        return ['selection' => $cells[0] ?? '', 'row' => $row, 'code' => $code, 'date' => sprintf('%04d-%s-%s', $year, substr($code, 5, 2), substr($code, 7, 2)),
            'farm_code' => substr($code, 2, 3), 'weight' => $cells[11], 'hands' => $hands, 'defects' => $defects,
            'occurrences' => $occurrences, 'score' => ($fingers - $occurrences) / $fingers * 100,
            'packer' => $cells[5] ?? null, 'hand_code' => $cells[12] ?? null, 'brand' => $cells[13] ?? null,
            'consignee' => $cells[14] ?? null, 'market' => $cells[15] ?? null, 'remarks' => $cells[196] ?? null];
    }

    /** @return array<int,array<int,string>> */
    private function templateHeaders(): array
    {
        $headers = [2 => [0 => 'Product selection'] + array_combine(range(1, 15), self::HEADERS), 3 => [], 4 => []];
        for ($hand = 0; $hand < InspectionSampleValidator::HAND_COUNT; $hand++) {
            $start = 16 + $hand * InspectionSampleValidator::HAND_WIDTH;
            $headers[2][$start] = 'HAND '.($hand + 1);
            foreach (['Weight', 'Calibration', 'Finger Length', 'No. of Fingers', 'Total defects'] as $offset => $label) {
                $headers[3][$start + $offset] = $label;
            }
            for ($slot = 0; $slot < 5; $slot++) {
                $column = $start + 5 + 2 * $slot;
                $headers[3][$column] = '#'.($slot + 1);
                $headers[4][$column] = 'Defect Code';
                $headers[4][$column + 1] = '# of Defects';
            }
        }
        $headers[2][196] = 'REMARKS';

        return $headers;
    }

    private function invalidLayout(): never
    {
        throw ValidationException::withMessages(['workbook' => 'Use the pre-departure inspection template with its original column and hand headers.']);
    }
}
