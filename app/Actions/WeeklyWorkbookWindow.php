<?php

namespace App\Actions;

use App\Models\User;

final class WeeklyWorkbookWindow
{
    public const TIMEZONE = 'Asia/Manila';

    private const HISTORICAL_YEAR = 2026;

    public static function isCurrentWeek(int $year, int $week): bool
    {
        return sprintf('%04d-W%02d', $year, $week) === now(self::TIMEZONE)->format('o-\WW');
    }

    /** @return non-empty-list<string> Current week first, followed by eligible estimate weeks. */
    public static function estimateWeeks(User $user): array
    {
        $today = now(self::TIMEZONE);
        $weeks = [$today->format('o-\WW'), $today->copy()->addWeek()->format('o-\WW')];

        if ($user->hasSystemAccess()) {
            $currentYear = (int) $today->format('o');
            for ($year = $currentYear + 1; $year >= self::HISTORICAL_YEAR; $year--) {
                for ($week = (new ReportingCalendar($year))->weekCount; $week >= 1; $week--) {
                    $key = sprintf('%04d-W%02d', $year, $week);
                    if (! in_array($key, $weeks, true)) {
                        $weeks[] = $key;
                    }
                }
            }
        }

        return $weeks;
    }

    /** @return non-empty-list<string> Current week first, then eligible historical weeks. */
    public static function weeks(User $user): array
    {
        $today = now(self::TIMEZONE);
        $current = $today->format('o-\WW');
        $weeks = [$current, $today->copy()->subWeek()->format('o-\WW')];
        if ($user->hasSystemAccess()) {
            for ($week = (new ReportingCalendar(self::HISTORICAL_YEAR))->weekCount; $week >= 1; $week--) {
                $key = sprintf('%04d-W%02d', self::HISTORICAL_YEAR, $week);
                if ($key < $weeks[1]) {
                    $weeks[] = $key;
                }
            }
        }

        return $weeks;
    }
}
