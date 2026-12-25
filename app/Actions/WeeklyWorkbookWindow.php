<?php

namespace App\Actions;

use App\Models\User;

final class WeeklyWorkbookWindow
{
    public const TIMEZONE = 'Asia/Manila';

    public static function isCurrentWeek(int $year, int $week): bool
    {
        return sprintf('%04d-W%02d', $year, $week) === now(self::TIMEZONE)->format('o-\WW');
    }

    /** @return non-empty-list<string> Current week first, followed by eligible estimate weeks. */
    public static function estimateWeeks(User $user): array
    {
        $today = now(self::TIMEZONE);
        $weeks = [$today->format('o-\WW'), $today->copy()->addWeek()->format('o-\WW')];

        return $weeks;
    }

    /** @return non-empty-list<string> Current week first, then eligible historical weeks. */
    public static function weeks(User $user): array
    {
        $today = now(self::TIMEZONE);
        $current = $today->format('o-\WW');
        $weeks = [$current, $today->copy()->subWeek()->format('o-\WW')];

        return $weeks;
    }
}
