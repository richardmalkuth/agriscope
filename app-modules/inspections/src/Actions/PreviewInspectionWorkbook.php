<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use Illuminate\Validation\ValidationException;

final class PreviewInspectionWorkbook
{
    private const HEADERS = ['Date', 'Boxcode', 'Phcode', 'Grower Name', 'Packer Code', 'Time Code', 'Day Code', 'Total no. of Fingers', 'No. of Fingers with Defects', 'Score', 'Box Weight', 'Hand Code', 'Brand', 'Consignee', 'Market'];

    public function __construct(private InspectionWorkbookReader $reader, private InspectionSampleValidator $validator) {}

    /** @return array{ready:bool,samples:int,errors:list<array{row:int,field:string,reason:string}>,unknownCode:bool} */
    public function handle(string $path, Organization $organization, int $year, int $week): array
    {
        $packingYear = (int) now()->format('Y');
        $farms = $organization->operationalSites()->withTrashed()->whereRelation('type', 'name', 'Farm')->get(['code', 'box_farm_code', 'archived_at']);
        $catalog = [];
        foreach ($farms as $farm) {
            $code = $farm->box_farm_code ?? $farm->code;
            $catalog[$code] = ($catalog[$code] ?? 0) + (int) ! $farm->trashed();
        }
        $errors = [];
        $samples = 0;
        $unknownCode = false;
        $headers = $this->templateHeaders();
        $seenSamples = [];
        foreach ($this->reader->rows($path) as $number => $cells) {
            if ($number < 5) {
                if (isset($headers[$number]) && array_filter($cells, static fn ($value): bool => $value !== null && $value !== '') !== $headers[$number]) {
                    $this->invalidLayout();
                }

                continue;
            }
            foreach ($cells as $index => $value) {
                if (in_array($index, [3, 4, 6, 7, 8, 9, 10], true) || ($index >= 20 && $index < 196 && ($index - 20) % InspectionSampleValidator::HAND_WIDTH === 0)) {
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
            $fingerprint = hash('sha256', serialize(array_filter($cells, static fn ($value): bool => $value !== null && $value !== '')));
            $seenSamples[$fingerprint][] = $number;
            foreach ($cells as $index => $value) {
                if ($value === '[formula]') {
                    $errors[] = ['row' => $number, 'field' => 'Input column '.($index + 1), 'reason' => 'Enter a value in this input cell. Only calculated columns may contain formulas.'];
                }
            }
            $row = $this->validator->validate($cells, $number, $year, $week, $packingYear, $catalog);
            array_push($errors, ...$row['errors']);
            $unknownCode = $unknownCode || $row['unknownCode'];
        }
        foreach ($seenSamples as $rows) {
            if (count($rows) > 1) {
                foreach ($rows as $number) {
                    $errors[] = ['row' => $number, 'field' => 'Sample', 'reason' => 'Identical sampled box entries in '.count($rows).' rows, starting at row '.$rows[0].'.'];
                }
            }
        }
        if (! $samples) {
            $errors[] = ['row' => 0, 'field' => 'Workbook', 'reason' => 'Enter at least one sampled box in the inspection template.'];
        }

        return ['ready' => $samples > 0 && ! $errors, 'samples' => $samples, 'errors' => $errors, 'unknownCode' => $unknownCode];
    }

    /** @return array<int,array<int,string>> */
    private function templateHeaders(): array
    {
        $headers = [2 => array_combine(range(1, 15), self::HEADERS), 3 => [], 4 => []];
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
