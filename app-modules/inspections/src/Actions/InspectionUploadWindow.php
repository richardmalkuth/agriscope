<?php

namespace Modules\Inspections\Actions;

use App\Actions\WeeklyWorkbookWindow;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class InspectionUploadWindow
{
    public const TIMEZONE = WeeklyWorkbookWindow::TIMEZONE;

    /** @return non-empty-list<string> */
    public static function weeks(User $user): array
    {
        return WeeklyWorkbookWindow::weeks($user);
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
