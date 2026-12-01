<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('help_article_versions')->insert([
            'scope' => 'global', 'slug' => 'weekly-farm-report', 'version' => 1, 'audience' => 'staff',
            'title' => 'Report production for one farm',
            'sections' => json_encode([
                ['access' => 'report', 'heading' => 'View one week of farm production', 'body' => 'In Weekly production history, open Weekly farm report. Select the Farm, enter the ISO year and ISO week, then select View report. Check the farm code and date range above the results. The table shows produced boxes by item code, product specification, and grade, followed by the farm total.'],
                ['access' => 'report', 'heading' => 'View one farm for a reporting period', 'body' => 'From the weekly report, select Back to production history. Choose the Farm, ISO year, and Period. Set Quarter and ISO week to All, then select Apply filters. The total covers the matching production records for that farm across the period.'],
                ['access' => 'report', 'heading' => 'Include ISO week 53 in period 13', 'body' => 'Periods normally contain four ISO weeks. Period 13 starts with week 49 and includes week 53 whenever the ISO year has one. For example, 28 December 2026 through 3 January 2027 is ISO year 2026, week 53. Select 2026 and period 13 in production history to include that week.'],
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    public function down(): void
    {
        DB::table('help_article_versions')->where('scope', 'global')->where('slug', 'weekly-farm-report')->delete();
    }
};
