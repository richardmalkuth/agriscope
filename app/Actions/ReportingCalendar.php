<?php

namespace App\Actions;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class ReportingCalendar
{
    private DateTimeImmutable $lastWeekOfYear;

    public int $weekCount;

    public function __construct(public int $isoYear)
    {
        if ($isoYear < 1 || $isoYear > 9999) {
            throw new InvalidArgumentException('The ISO week-year must be between 1 and 9999.');
        }

        // December 28 always belongs to the final ISO week of its calendar year.
        $this->lastWeekOfYear = new DateTimeImmutable(sprintf('%04d-12-28', $isoYear), new DateTimeZone('UTC'));
        $this->weekCount = (int) $this->lastWeekOfYear->format('W');
    }

    public function periodForWeek(int $week): int
    {
        if ($week < 1 || $week > $this->weekCount) {
            throw new InvalidArgumentException("ISO week-year {$this->isoYear} has weeks 1 through {$this->weekCount}.");
        }

        return min(13, intdiv($week - 1, 4) + 1);
    }

    public function quarterForPeriod(int $period): int
    {
        if ($period < 1 || $period > 13) {
            throw new InvalidArgumentException('The reporting period must be between 1 and 13.');
        }

        return min(4, intdiv($period - 1, 3) + 1);
    }

    /** @return non-empty-list<int> */
    public function weeksInPeriod(int $period): array
    {
        $this->quarterForPeriod($period);
        $firstWeek = ($period - 1) * 4 + 1;
        $lastWeek = $period === 13 ? $this->weekCount : $period * 4;

        return range($firstWeek, $lastWeek);
    }

    /** @return non-empty-list<int> */
    public function periodsInQuarter(int $quarter): array
    {
        if ($quarter < 1 || $quarter > 4) {
            throw new InvalidArgumentException('The reporting quarter must be between 1 and 4.');
        }

        return range(($quarter - 1) * 3 + 1, $quarter === 4 ? 13 : $quarter * 3);
    }

    public function week(int $week): ReportingDateRange
    {
        $this->periodForWeek($week);

        return $this->dateRange($week, $week);
    }

    public function period(int $period): ReportingDateRange
    {
        $weeks = $this->weeksInPeriod($period);

        return $this->dateRange($weeks[0], end($weeks));
    }

    public function quarter(int $quarter): ReportingDateRange
    {
        $periods = $this->periodsInQuarter($quarter);

        return new ReportingDateRange(
            $this->period($periods[0])->start,
            $this->period(end($periods))->endExclusive,
        );
    }

    private function dateRange(int $firstWeek, int $lastWeek): ReportingDateRange
    {
        return new ReportingDateRange(
            $this->lastWeekOfYear->setISODate($this->isoYear, $firstWeek),
            $this->lastWeekOfYear->setISODate($this->isoYear, $lastWeek)->modify('+1 week'),
        );
    }
}
