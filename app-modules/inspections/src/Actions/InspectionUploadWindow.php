<?php

namespace Modules\Inspections\Actions;

use App\Actions\ReportingCalendar;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class InspectionUploadWindow
{
    public const TIMEZONE = 'Asia/Manila';

    private const HISTORICAL_YEAR = 2026;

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

    public static function isClosed(string $week): bool
    {
        return $week !== 'all' && $week < now(self::TIMEZONE)->format('o-\WW');
    }

    public static function ensureOpen(User $user, int $year, int $week, string $field = 'week'): void
    {
        $key = sprintf('%04d-W%02d', $year, $week);
        if (! in_array($key, self::weeks($user), true)) {
            throw ValidationException::withMessages([$field => "Week {$key} is not open for inspection uploads (Asia/Manila)."]);
        }
    }
}
