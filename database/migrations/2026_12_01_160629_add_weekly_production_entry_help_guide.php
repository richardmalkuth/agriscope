<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('help_article_versions')->insert([
            'scope' => 'global', 'slug' => 'weekly-production-entry', 'version' => 1, 'audience' => 'staff',
            'title' => 'Enter and correct weekly production',
            'sections' => json_encode([
                ['access' => 'entry', 'heading' => 'Enter produced boxes for one farm and week', 'body' => 'In Weekly production history, select Enter weekly production. Choose the farm, ISO year, and ISO week. For each item and grade you want to update, enter the total number of produced boxes for the week. For example, to correct 100 boxes to 105, enter 105. Select Preview entries.'],
                ['access' => 'entry', 'heading' => 'Why does preview ask for a new or changed quantity?', 'body' => 'Preview opens when at least one item has a new or changed quantity. Leaving every quantity blank or entering the same totals already on record produces no changes. A blank preserves the recorded value. Enter 0 only when the intended total is zero boxes. Check the farm and week, change the intended item, and select Preview entries again. If the recorded totals are already correct, there is nothing to confirm.'],
                ['access' => 'entry', 'heading' => 'Review and confirm the changes', 'body' => 'Check the farm, ISO week, item code, grade, and previous and new box totals in the preview. Select Edit entries to make a correction. Select Confirm production to save the reviewed changes and return to the filtered production history.'],
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    public function down(): void
    {
        DB::table('help_article_versions')->where('scope', 'global')->where('slug', 'weekly-production-entry')->delete();
    }
};
