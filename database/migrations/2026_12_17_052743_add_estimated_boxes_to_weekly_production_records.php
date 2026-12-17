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
        Schema::table('weekly_production_records', function (Blueprint $table) {
            $table->unsignedBigInteger('estimated_boxes')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('weekly_production_records', function (Blueprint $table) {
            $table->dropColumn('estimated_boxes');
        });
    }
};
