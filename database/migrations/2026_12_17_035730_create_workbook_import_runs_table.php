<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workbook_import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('workflow', 16);
            $table->string('filename');
            $table->string('week', 8)->nullable();
            $table->string('status', 16);
            $table->unsignedInteger('entries')->nullable();
            $table->unsignedInteger('error_count')->default(0);
            $table->unsignedInteger('validation_ms')->nullable();
            $table->json('errors')->nullable();
            $table->unsignedBigInteger('inspection_preview_id')->nullable()->unique();
            $table->timestampTz('created_at')->index();
            $table->timestampTz('confirmed_at')->nullable();
            $table->index(['organization_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workbook_import_runs');
    }
};
