<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_boxes', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['organization_id', 'customer_id', 'farm_id']);
        });

        DB::table('inspection_boxes')->select(['id', 'organization_id', 'sample'])->chunkById(500, function ($boxes): void {
            $samples = $boxes->map(fn ($box) => json_decode($box->sample, true, flags: JSON_THROW_ON_ERROR));
            $assignments = DB::table('customer_product_specifications')
                ->whereIn('id', $samples->pluck('customer_product_specification_id')->filter()->unique())
                ->get(['id', 'organization_id', 'customer_id'])->keyBy('id');
            foreach ($boxes as $index => $box) {
                $assignmentId = $samples[$index]['customer_product_specification_id'] ?? null;
                $assignment = $assignments->get($assignmentId);
                if ($assignment && $assignment->organization_id === $box->organization_id) {
                    DB::table('inspection_boxes')->where('id', $box->id)->update(['customer_id' => $assignment->customer_id]);
                }
            }
        });

        Schema::create('inspection_weekly_publications', function (Blueprint $table) {
            $table->foreignId('organization_id');
            $table->foreignId('farm_id');
            $table->string('reporting_week', 8);
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at');
            $table->primary(['organization_id', 'reporting_week', 'farm_id'], 'inspection_weekly_publications_pk');
            $table->foreign(['organization_id', 'farm_id'])->references(['organization_id', 'id'])->on('operational_sites');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_weekly_publications');
        Schema::table('inspection_boxes', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'customer_id', 'farm_id']);
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
