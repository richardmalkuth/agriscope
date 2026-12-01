<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('help_article_versions', function (Blueprint $table) {
            $table->foreignId('drafted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('declined_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('help_article_versions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('drafted_by');
            $table->dropColumn('declined_at');
        });
    }
};
