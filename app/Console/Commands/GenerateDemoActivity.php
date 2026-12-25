<?php

namespace App\Console\Commands;

use App\Actions\GenerateDemoInspections;
use App\Actions\GenerateDemoProduction;
use App\Actions\WeeklyWorkbookWindow;
use App\Actions\WorkbookImportHistory;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inspections\Actions\WeeklyInspectionPublication;
use RuntimeException;

#[Signature('demo:activity {activity : estimate, actual, inspection, close or backfill} {--reset-production : Clear legacy demo weekly production once before the eight-week backfill}')]
#[Description('Generate fictional activity exclusively in the designated public demo')]
class GenerateDemoActivity extends Command
{
    public function handle(WeeklyInspectionPublication $publication): int
    {
        $activity = $this->argument('activity');
        if (! in_array($activity, ['estimate', 'actual', 'inspection', 'close', 'backfill'], true) || ($this->option('reset-production') && $activity !== 'backfill')) {
            $this->error('Choose a valid activity. Only backfill accepts --reset-production.');

            return self::INVALID;
        }
        $org = Organization::where('demo_key', Organization::PUBLIC_DEMO)->first();
        if (! $org) {
            $this->warn('No public demo configured.');

            return self::SUCCESS;
        }
        $today = CarbonImmutable::now(WeeklyWorkbookWindow::TIMEZONE)->startOfDay();
        if (in_array($activity, ['actual', 'inspection'], true) && $today->isWeekend()) {
            return self::SUCCESS;
        }
        $actor = DB::transaction(function () use ($org, $today): User {
            Organization::whereKey($org->id)->where('demo_key', Organization::PUBLIC_DEMO)->lockForUpdate()->sole();
            $actor = User::withTrashed()->firstOrNew(['email' => 'demo-automation@example.test']);
            if (! $actor->exists) {
                $actor->forceFill(['name' => 'Demo automation', 'password' => Str::random(64), 'deleted_at' => now()])->save();
            }
            if (! $actor->trashed() || $actor->name !== 'Demo automation') {
                throw new RuntimeException('Demo automation requires its disabled service account.');
            }
            if ($this->option('reset-production') && ! DB::table('demo_activity_runs')->where('organization_id', $org->id)->where('activity', 'reset')->exists()) {
                if (! in_array('production', $org->enabled_workflows, true) || DB::table('production_batches')->where('organization_id', $org->id)->exists()) {
                    throw new RuntimeException('Reset is available only before the first demo receipt.');
                }
                $count = DB::table('weekly_production_records')->where('organization_id', $org->id)->where('commodity_id', DB::table('commodities')->select('id')->where('code', 'banana'))->delete();
                DB::table('demo_activity_runs')->insert(['organization_id' => $org->id, 'activity' => 'reset', 'activity_date' => $today->toDateString(), 'created_at' => now()]);
                $this->audit($org, $actor, 'reset', $today, $count);
            }

            return $actor;
        });
        $monday = $today->startOfWeek(CarbonImmutable::MONDAY);
        if ($activity === 'backfill') {
            for ($i = 8; $i >= 1; $i--) {
                $start = $monday->subWeeks($i);
                $this->generate($org, $actor, 'estimate', $start);
                for ($day = 0; $day < 5; $day++) {
                    $this->generate($org, $actor, 'actual', $start->addDays($day));
                    $this->generate($org, $actor, 'inspection', $start->addDays($day));
                }
                $this->generate($org, $actor, 'fill', $start->addDays(4));
            }
        } elseif ($activity === 'close') {
            $this->generate($org, $actor, 'fill', $monday->subDays(3));
        } else {
            $this->generate($org, $actor, $activity, $activity === 'estimate' ? $monday->addWeek() : $today);

            return self::SUCCESS;
        }
        if (in_array('inspection', $org->enabled_workflows, true)) {
            $weeks = DB::table('inspection_submissions')->where('organization_id', $org->id)
                ->where('reporting_week', '<=', WeeklyInspectionPublication::latest($org))->distinct()->pluck('reporting_week');
            foreach ($weeks as $week) {
                $ids = [];
                foreach ($publication->staffRows($org, $week) as $row) {
                    if (! $row['published'] && $row['boxes'] > 0) {
                        $ids[] = $row['id'];
                    }
                }
                if ($ids) {
                    $publication->publish($org, $week, $ids, $actor->id);
                }
            }
        }

        return self::SUCCESS;
    }

    private function generate(Organization $org, User $actor, string $activity, CarbonImmutable $date): void
    {
        $workflow = match ($activity) {
            'estimate' => 'estimate',
            'inspection' => 'inspection',
            default => 'production',
        };
        $required = $workflow === 'inspection' ? 'inspection' : 'production';
        if (! in_array($required, $org->enabled_workflows, true)) {
            return;
        }
        $day = $date->toDateString();
        $week = $date->format('o-\WW');
        $filename = "Demo-{$activity}-{$day}.xlsx";
        $key = ['organization_id' => $org->id, 'activity' => $activity, 'activity_date' => $day];
        if ($activity === 'inspection' && DB::table('inspection_weekly_publications')->where('organization_id', $org->id)->where('reporting_week', $week)->exists()) {
            $this->line("Skipping inspection generation for {$week} because publication has started.");

            return;
        }
        if (DB::table('demo_activity_runs')->where($key)->exists()) {
            return;
        }
        $started = microtime(true);
        $run = DB::table('workbook_import_runs')->insertGetId(['organization_id' => $org->id, 'user_id' => $actor->id, 'workflow' => $workflow, 'week' => $week, 'filename' => $filename, 'status' => 'processing', 'created_at' => now()]);
        try {
            DB::transaction(function () use ($key, $org, $actor, $activity, $date, $run, $workflow, $filename, $started, $week, $required) {
                $current = Organization::whereKey($org->id)->where('demo_key', Organization::PUBLIC_DEMO)->lockForUpdate()->sole();
                if (! in_array($required, $current->enabled_workflows, true) || ! DB::table('demo_activity_runs')->insertOrIgnore($key + ['created_at' => now()])) {
                    DB::table('workbook_import_runs')->where('id', $run)->delete();

                    return;
                }
                if ($activity === 'inspection') {
                    app(GenerateDemoInspections::class)->generate($org, $actor, $date, $run, $started, $filename);
                    $entries = 100;
                } else {
                    $entries = app(GenerateDemoProduction::class)->generate($org, $actor, $date, $activity, $run);
                    WorkbookImportHistory::finishPreview($run, $started, $week, $entries);
                    WorkbookImportHistory::confirmed($org, $actor, $workflow, $run);
                }
                $this->audit($org, $actor, $activity, $date, $entries);
            }, 3);
            $this->info("{$activity} {$day} complete.");
        } catch (\Throwable $exception) {
            DB::table('workbook_import_runs')->where('id', $run)->update(['status' => 'failed', 'error_count' => 1, 'errors' => '["Demo generation failed. Check the command log before retrying."]']);
            throw $exception;
        }
    }

    private function audit(Organization $org, User $actor, string $activity, CarbonImmutable $date, int $entries): void
    {
        DB::table('audit_events')->insert(['organization_id' => $org->id, 'user_id' => $actor->id, 'action' => 'demo.'.$activity, 'occurred_at' => now(), 'details' => json_encode(['date' => $date->toDateString(), 'entries' => $entries], JSON_THROW_ON_ERROR)]);
    }
}
