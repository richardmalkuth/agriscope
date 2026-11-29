<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('operational_sites')->exists()) {
            throw new RuntimeException('Existing sites need an explicit grower and code mapping before this migration.');
        }

        Schema::create('growers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 64);
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
            $table->unique(['organization_id', 'id']);
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'parent_operational_site_id']);
            $table->dropIndex('operational_sites_parent_index');
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->renameColumn('parent_operational_site_id', 'paired_farm_id');
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->foreignId('grower_id');
            $table->string('code', 64);
            $table->unique('paired_farm_id');
            $table->unique(['grower_id', 'operational_site_type_id', 'code'], 'sites_grower_type_code_unique');
            $table->unique(['grower_id', 'id', 'code'], 'sites_pair_target_unique');
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->foreign(['organization_id', 'grower_id'])->references(['organization_id', 'id'])->on('growers');
            $table->foreign(['grower_id', 'paired_farm_id', 'code'])
                ->references(['grower_id', 'id', 'code'])->on('operational_sites');
        });
    }

    public function down(): void
    {
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'grower_id']);
            $table->dropForeign(['grower_id', 'paired_farm_id', 'code']);
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->dropUnique(['paired_farm_id']);
            $table->dropUnique('sites_pair_target_unique');
            $table->dropUnique('sites_grower_type_code_unique');
            $table->dropColumn(['grower_id', 'code']);
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->renameColumn('paired_farm_id', 'parent_operational_site_id');
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->index(['organization_id', 'parent_operational_site_id'], 'operational_sites_parent_index');
            $table->foreign(['organization_id', 'parent_operational_site_id'])->references(['organization_id', 'id'])->on('operational_sites');
        });
        Schema::dropIfExists('growers');
    }
};
