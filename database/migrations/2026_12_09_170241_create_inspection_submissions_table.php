<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_previews', fn (Blueprint $table) => $table->json('validated_boxes')->nullable());
        Schema::create('inspection_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('preview_id')->nullable()->unique()->constrained('inspection_previews')->nullOnDelete();
            $table->string('filename');
            $table->string('reporting_week', 8);
            $table->timestampTz('created_at');
            $table->index(['organization_id', 'reporting_week']);
            $table->unique(['organization_id', 'id']);
        });
        Schema::create('inspection_boxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('submission_id');
            $table->foreign(['organization_id', 'submission_id'])->references(['organization_id', 'id'])->on('inspection_submissions');
            $table->foreignId('farm_id');
            $table->foreign(['organization_id', 'farm_id'])->references(['organization_id', 'id'])->on('operational_sites');
            $table->string('box_code', 11);
            $table->unique(['organization_id', 'box_code']);
            $table->string('farm_code', 3);
            $table->unsignedBigInteger('occurrences');
            $table->double('score');
            $table->json('sample');
        });
        Schema::create('inspection_box_defects', function (Blueprint $table) {
            $table->foreignId('box_id')->constrained('inspection_boxes');
            $table->string('code');
            $table->unsignedBigInteger('occurrences');
            $table->primary(['box_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_box_defects');
        Schema::dropIfExists('inspection_boxes');
        Schema::dropIfExists('inspection_submissions');
        Schema::table('inspection_previews', fn (Blueprint $table) => $table->dropColumn('validated_boxes'));
    }
};
