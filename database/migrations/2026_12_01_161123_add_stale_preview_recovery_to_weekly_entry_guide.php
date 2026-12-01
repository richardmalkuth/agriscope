<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $family = DB::table('help_article_versions')->where('scope', 'global')->where('slug', 'weekly-production-entry')->where('audience', 'staff');
            $versions = $family->orderByDesc('version')->lockForUpdate()->get();
            $base = $versions->first(fn ($row) => $row->declined_at === null);
            $sections = json_decode($base->sections, true, flags: JSON_THROW_ON_ERROR);
            if (isset($sections[3])) {
                return;
            }
            $sections[] = ['access' => 'entry', 'heading' => 'Recover from an outdated preview',
                'body' => 'A recorded quantity or an item in the product catalog changed after you previewed the entries. None of your proposed changes were saved. Select Edit entries and check the items still available. Keep or revise the intended weekly totals, then select Preview entries. For example, if you proposed 105 boxes when 100 were recorded, and the new preview shows 110 recorded, decide whether 105 is still correct. Check every changed row before selecting Confirm production.'];
            $content = json_encode($sections, JSON_THROW_ON_ERROR);
            if ($base->published_at === null) {
                DB::table('help_article_versions')->where('id', $base->id)->update(['sections' => $content]);
            } else {
                DB::table('help_article_versions')->insert([
                    'scope' => $base->scope, 'slug' => $base->slug, 'audience' => $base->audience,
                    'title' => $base->title, 'version' => $versions->first()->version + 1, 'sections' => $content,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Keep editorial history, including any revisions approved since this migration ran.
    }
};
