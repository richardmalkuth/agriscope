<?php

namespace App\Actions;

use App\Models\Organization;
use Cron\CronExpression;
use Illuminate\Support\Facades\Cache;

final class DemoSchedule
{
    public const TASKS = ['estimate' => '0 16 * * 5', 'actual' => '0 17 * * 1-5', 'inspection' => '0 18 * * 1-5', 'close' => '15 0 * * 1'];

    public static function record(string $activity, string $status): void
    {
        $id = Organization::where('demo_key', Organization::PUBLIC_DEMO)->value('id');
        if ($id) {
            Cache::put("demo-schedule:$id:$activity:$status", now(WeeklyWorkbookWindow::TIMEZONE)->format('Y-m-d H:i:s'), now()->addDays(30));
        }
    }

    /** @return list<array{activity:string,success:?string,failure:?string,next:string}> */
    public static function rows(Organization $org): array
    {
        if (! $org->isPublicDemo()) {
            return [];
        }
        $rows = [];
        foreach (self::TASKS as $activity => $cron) {
            $prefix = "demo-schedule:$org->id:$activity:";
            $rows[] = ['activity' => $activity, 'success' => Cache::get($prefix.'success'), 'failure' => Cache::get($prefix.'failure'),
                'next' => (new CronExpression($cron))->getNextRunDate(now(WeeklyWorkbookWindow::TIMEZONE))->format('Y-m-d H:i:s')];
        }

        return $rows;
    }
}
