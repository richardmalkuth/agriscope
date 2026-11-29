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
            $table->foreignId('parent_operational_site_id')->nullable();
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'parent_operational_site_id'], 'operational_sites_parent_index');
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->foreign(['organization_id', 'parent_operational_site_id'])
                ->references(['organization_id', 'id'])->on('operational_sites');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'parent_operational_site_id']);
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->dropIndex('operational_sites_parent_index');
            $table->dropUnique(['organization_id', 'id']);
            $table->dropColumn('parent_operational_site_id');
        });
    }
};
