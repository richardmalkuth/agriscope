<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('operational_issues', function (Blueprint $table) {
            $table->string('source_reporting_week', 8)->nullable();
            $table->string('source_defect_code')->nullable();
            $table->string('custom_category', 100)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('operational_issues', function (Blueprint $table) {
            $table->dropColumn(['source_reporting_week', 'source_defect_code', 'custom_category']);
        });
    }
};
