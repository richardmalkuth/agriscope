<?php

use App\Actions\DemoSchedule;
use App\Actions\WeeklyWorkbookWindow;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('audit:prune', function (): void {
    DB::table('audit_events')
        ->where('occurred_at', '<=', now()->subYearNoOverflow())
        ->delete();
})->purpose('Remove organization audit events after one year')->daily();

Artisan::command('inspection-previews:prune', function (): void {
    DB::table('inspection_previews')->where('created_at', '<=', now()->subDays(90))->delete();
})->purpose('Remove inspection preview history after 90 days')->daily();

Artisan::command('workbook-import-runs:prune', function (): void {
    DB::table('workbook_import_runs')->where('created_at', '<=', now()->subDays(90))->delete();
})->purpose('Remove workbook import history after 90 days')->daily();

foreach (DemoSchedule::TASKS as $activity => $cron) {
    Schedule::command('demo:activity '.$activity)
        ->timezone(WeeklyWorkbookWindow::TIMEZONE)->cron($cron)->withoutOverlapping(90)
        ->onSuccess(fn () => DemoSchedule::record($activity, 'success'))
        ->onFailure(fn () => DemoSchedule::record($activity, 'failure'));
}
