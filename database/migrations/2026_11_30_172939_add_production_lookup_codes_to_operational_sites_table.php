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
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->string('packing_house_code', 64)->nullable();
            $table->string('production_ph_code', 64)->nullable();
            $table->index(['organization_id', 'packing_house_code', 'production_ph_code'], 'sites_production_lookup');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->dropIndex('sites_production_lookup');
            $table->dropColumn(['packing_house_code', 'production_ph_code']);
        });
    }
};
