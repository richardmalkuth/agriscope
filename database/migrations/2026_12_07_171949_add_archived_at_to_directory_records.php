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
        foreach (['customers', 'growers', 'operational_sites'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->softDeletesTz('archived_at'));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['customers', 'growers', 'operational_sites'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropSoftDeletes('archived_at'));
        }
    }
};
