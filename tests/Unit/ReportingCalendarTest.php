<?php

use App\Actions\ReportingCalendar;

test('week lookup identifies its reporting period and quarter', function (int $week, int $period, int $quarter) {
    $calendar = new ReportingCalendar(2026);
    expect($calendar->periodForWeek($week))->toBe($period)
        ->and($calendar->quarterForPeriod($period))->toBe($quarter);
})->with([[1, 1, 1], [4, 1, 1], [5, 2, 1], [12, 3, 1], [13, 4, 2], [24, 6, 2], [25, 7, 3],
    [36, 9, 3], [37, 10, 4], [48, 12, 4], [49, 13, 4], [52, 13, 4], [53, 13, 4]]);

test('week period and quarter filters include the entire final Sunday and exclude the next ISO year', function () {
    $calendar = new ReportingCalendar(2026);
    $nextYear = new ReportingCalendar(2027);
    $week = $calendar->week(53);
    $period = $calendar->period(13);
    $quarter = $calendar->quarter(4);
    expect($week->start->format('Y-m-d'))->toBe('2026-12-28')
        ->and($period->start->format('Y-m-d'))->toBe('2026-11-30')
        ->and($quarter->start->format('Y-m-d'))->toBe('2026-09-07');
    foreach ([$week, $period, $quarter] as $range) {
        expect($range->lastDay()->format('Y-m-d'))->toBe('2027-01-03')
            ->and($range->endExclusive->format('Y-m-d H:i:s P'))->toBe('2027-01-04 00:00:00 +00:00')
            ->and($range->endExclusive)->toEqual($nextYear->week(1)->start);
    }
    expect($nextYear->period(1)->start)->toEqual($nextYear->quarter(1)->start);
});

test('all reporting filters partition the ISO year without gaps or overlaps', function (int $year, int $weeks) {
    $calendar = new ReportingCalendar($year);
    $nextStart = $calendar->week(1)->start;
    $includedWeeks = [];
    foreach ([1 => [1, 2, 3], 2 => [4, 5, 6], 3 => [7, 8, 9], 4 => [10, 11, 12, 13]] as $quarter => $periods) {
        expect($calendar->periodsInQuarter($quarter))->toBe($periods)
            ->and($calendar->quarter($quarter)->start)->toEqual($nextStart);
        foreach ($periods as $period) {
            expect($calendar->period($period)->start)->toEqual($nextStart);
            foreach ($calendar->weeksInPeriod($period) as $week) {
                $range = $calendar->week($week);
                expect($range->start)->toEqual($nextStart)
                    ->and($range->start->format('o-W-N'))->toBe(sprintf('%d-%02d-1', $year, $week))
                    ->and($calendar->periodForWeek($week))->toBe($period);
                $includedWeeks[] = $week;
                $nextStart = $range->endExclusive;
            }
            expect($calendar->period($period)->endExclusive)->toEqual($nextStart);
        }
        expect($calendar->quarter($quarter)->endExclusive)->toEqual($nextStart);
    }
    expect($includedWeeks)->toBe(range(1, $weeks))
        ->and($nextStart)->toEqual((new ReportingCalendar($year + 1))->week(1)->start);
})->with([[2025, 52], [2026, 53]]);

test('invalid calendar selections are rejected instead of rolling into adjacent ranges', function (string $selection, int $number) {
    $calendar = new ReportingCalendar(2025);
    expect(fn () => $calendar->$selection($number))->toThrow(InvalidArgumentException::class);
})->with([['week', 0], ['week', 53], ['week', 54], ['period', 0], ['period', 14], ['quarter', 0], ['quarter', 5]]);

test('rejects invalid ISO week-years', function (int $year) {
    expect(fn () => new ReportingCalendar($year))->toThrow(InvalidArgumentException::class);
})->with([0, 10000]);
