<?php

namespace Modules\Inspections\Actions;

use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class InspectionDemoWorkbook
{
    public const CODE = '047';

    public const LAST_ROW = 14;

    public const SAMPLE_COUNT = 10;

    /** @return list<string> */
    public static function sampleCodes(Organization $organization, int $year, int $week, ?int $weekday = null, int $count = self::SAMPLE_COUNT): array
    {
        $start = CarbonImmutable::now()->setISODate($year, $week, 1);
        abort_unless((int) $start->format('o') === $year, 422, 'Choose a valid week.');
        $dates = [];
        for ($day = 0; $day < 7; $day++) {
            $date = $start->addDays($day);
            if ($weekday !== null && $weekday !== $day + 1) {
                continue;
            }
            $dates[] = $date->format('mdN');
        }
        $weeklyCounts = DB::table('inspection_boxes as b')
            ->join('inspection_submissions as s', 's.id', '=', 'b.submission_id')
            ->where('s.organization_id', $organization->id)
            ->where('s.reporting_week', $start->format('o-\WW'))
            ->selectRaw('b.farm_code, COUNT(*) as box_count')->groupBy('b.farm_code')
            ->pluck('box_count', 'farm_code');
        $farms = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')->whereHas('grower')
            ->when($organization->isPublicDemo(), fn ($query) => $query->whereNotIn('id', DB::table('inspection_weekly_publications')->where('organization_id', $organization->id)->where('reporting_week', $start->format('o-\WW'))->select('farm_id')))
            ->get(['box_farm_code', 'code'])->map(fn ($farm) => $farm->box_farm_code ?? $farm->code)
            ->filter(fn ($code) => preg_match('/^[0-9]{3}$/D', $code) === 1)->unique()->shuffle()
            ->sortBy(fn (string $code): int => (int) $weeklyCounts->get($code, 0));
        $used = DB::table('inspection_boxes')->where('organization_id', $organization->id)
            ->whereIn(DB::raw('substr(box_code, 6, 5)'), $dates)->pluck('box_code')->flip();
        $pools = [];
        $counts = [];
        foreach ($farms as $farm) {
            $available = [];
            foreach ($dates as $date) {
                for ($hour = 4; $hour <= 11; $hour++) {
                    foreach (range(1, 9) as $packer) {
                        $candidate = sprintf('%02d%s%s%s', $hour, $farm, $date, $packer);
                        if (! $used->has($candidate)) {
                            $available[] = $candidate;
                        }
                    }
                }
            }
            if ($available !== []) {
                shuffle($available);
                $pools[$farm] = array_slice($available, 0, $count);
                $counts[$farm] = (int) $weeklyCounts->get($farm, 0);
                if (count($pools) === $count) {
                    break;
                }
            }
        }

        $samples = [];
        while ($counts !== [] && count($samples) < $count) {
            $farm = array_search(min($counts), $counts, true);
            $samples[] = array_pop($pools[$farm]);
            $counts[$farm]++;
            if ($pools[$farm] === []) {
                unset($pools[$farm], $counts[$farm]);
            }
        }
        abort_if(count($samples) < $count, 422, 'There are too few available demo box codes for this week.');
        shuffle($samples);

        return $samples;
    }

    /**
     * @param  array<string,array{hand_code:string}>  $options
     * @return array<string,int>
     */
    public static function handCounts(array $options): array
    {
        $counts = [];
        foreach ($options as $label => $option) {
            $code = $option['hand_code'];
            if (ctype_digit($code) && (int) $code >= 1 && (int) $code <= InspectionSampleValidator::HAND_COUNT) {
                $counts[$label] = (int) $code;
            } elseif (preg_match('/^CL[1-9][0-9]*$/D', $code) === 1) {
                $counts[$label] = InspectionSampleValidator::HAND_COUNT;
            }
        }

        return $counts;
    }

    /**
     * @param  array<string,array{id:int,customer_id:int,hand_code:string,brand:string,consignee:string,market:string}>  $options
     * @param  non-empty-array<string,int>  $handCounts
     * @return list<string>
     */
    public static function sampleProducts(Organization $organization, array $options, array $handCounts, int $sampleCount): array
    {
        $productsByCustomer = [];
        foreach (array_keys($handCounts) as $label) {
            $productsByCustomer[$options[$label]['customer_id']][] = $label;
        }

        $customerIds = array_keys($productsByCustomer);
        $confirmedCounts = DB::table('inspection_boxes')->where('organization_id', $organization->id)
            ->whereIn('customer_id', $customerIds)->groupBy('customer_id')
            ->select('customer_id')->selectRaw('count(*) as boxes')->pluck('boxes', 'customer_id');
        $counts = [];
        foreach ($customerIds as $customerId) {
            $counts[$customerId] = (int) $confirmedCounts->get($customerId, 0);
        }

        $products = [];
        for ($index = 0; $index < $sampleCount; $index++) {
            $fewest = min($counts);
            $candidates = array_keys(array_filter($counts, fn (int $count): bool => $count === $fewest));
            $customerId = $candidates[array_rand($candidates)];
            $selections = $productsByCustomer[$customerId];
            $products[] = $selections[array_rand($selections)];
            $counts[$customerId]++;
        }

        return $products;
    }

    /** @param list<string> $codes
     * @param  non-empty-array<string,int>  $handCounts
     * @param  list<string>  $products
     * @param  array<string,array{id:int,customer_id:int,hand_code:string,brand:string,consignee:string,market:string}>  $options
     */
    public static function fillSamples(Worksheet $sheet, array $codes, array $handCounts, array $products, array $options): void
    {
        $defectRules = InspectionDefects::activeCountingRules();
        $defects = array_keys($defectRules);
        $ordinaryDefects = array_keys(array_filter($defectRules, fn (bool $wholeHand) => ! $wholeHand));
        foreach ($codes as $index => $code) {
            $row = 5 + $index;
            $product = $products[$index];
            $sheet->setCellValueExplicit("A{$row}", $product, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$row}", $code, DataType::TYPE_STRING);
            $handCount = $handCounts[$product];
            $isClusterPack = str_starts_with($options[$product]['hand_code'], 'CL');
            $boxWeight = 0;
            for ($hand = 0; $hand < $handCount; $hand++) {
                $column = 17 + $hand * InspectionSampleValidator::HAND_WIDTH;
                $weight = $isClusterPack ? random_int(45, 70) / 100 : round(random_int(1200, 1400) / (100 * $handCount), 2);
                $boxWeight += $weight;
                $fingers = $isClusterPack ? random_int(4, 8) : random_int(12, 20);
                $roll = random_int(1, 100);
                $defectKinds = match (true) {
                    $roll <= 15 => 0,
                    $roll <= 45 => 1,
                    $roll <= 70 => 2,
                    $roll <= 85 => 3,
                    $roll <= 95 => 4,
                    default => 5,
                };
                $defectPool = $defectKinds === 1 ? $defects : $ordinaryDefects;
                shuffle($defectPool);
                $entries = [];
                $affectedFingers = 0;
                foreach (array_slice($defectPool, 0, $defectKinds) as $defect) {
                    $count = $defectRules[$defect] ? $fingers : random_int(1, 3);
                    $entries[] = $defect;
                    $entries[] = $count;
                    $affectedFingers += $count;
                }
                $fingers = max($fingers, $affectedFingers);
                $sheet->fromArray([[$weight, random_int(38, 46), random_int(190, 240) / 10, $fingers]], null, Coordinate::stringFromColumnIndex($column).$row);
                if ($entries !== []) {
                    $sheet->fromArray([$entries], null, Coordinate::stringFromColumnIndex($column + 5).$row);
                }
            }
            $sheet->setCellValue("L{$row}", $isClusterPack ? random_int(1200, 1400) / 100 : round($boxWeight, 2));
        }
        $sheet->getStyle('A1:GO'.self::LAST_ROW)->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $sheet->setCellValue('D1', 'This sample workbook is ready to upload. It contains fictional inspection data.');
    }

    public static function prepare(Spreadsheet $book): void
    {
        $sheet = $book->getSheet(0);

        $sheet->setAutoFilter('B4:P14');
        $sheet->getStyle('A:GO')->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $sheet->getStyle('A1:GO14')->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $sheet->mergeCells('D1:P1')->setCellValue('D1', 'One box per row (5–14). Enter the box code with its leading zero. Choose the product in column A. Date, farm details and packer code fill automatically. Correct unknown farm codes before upload.');
        $sheet->getStyle('D1')->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(1)->setRowHeight(45);
        for ($column = 2; $column <= 197; $column++) {
            $letter = Coordinate::stringFromColumnIndex($column);
            if ($sheet->getCell($letter.'5')->isFormula()) {
                continue;
            }
            $style = $sheet->getStyle($letter.'5:'.$letter.self::LAST_ROW);
            $style->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        }
        $sheet->getStyle('A5:A14')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle('B5:B14')->getNumberFormat()->setFormatCode('@');
        foreach ($book->getWorksheetIterator() as $tab) {
            $tab->getProtection()->setSheet(true)->setPassword(bin2hex(random_bytes(16)));
        }
    }
}
