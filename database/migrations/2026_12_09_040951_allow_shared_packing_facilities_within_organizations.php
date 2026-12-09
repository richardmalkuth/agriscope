<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->string('box_farm_code', 3)->nullable();
        });

        Schema::table('farm_facility_assignments', function (Blueprint $table) {
            $table->dropForeign(DB::getDriverName() === 'sqlite' ? ['organization_id', 'grower_id', 'facility_id'] : 'assignment_facility_id_fk');
            $table->foreign(['organization_id', 'facility_id'], 'assignment_facility_org_fk')
                ->references(['organization_id', 'id'])->on('operational_sites')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('farm_facility_assignments as a')
            ->join('operational_sites as facility', 'facility.id', '=', 'a.facility_id')
            ->whereColumn('a.grower_id', '!=', 'facility.grower_id')->exists()) {
            throw new RuntimeException('Remove cross-grower facility assignments before rolling back.');
        }

        Schema::table('farm_facility_assignments', function (Blueprint $table) {
            $table->dropForeign(DB::getDriverName() === 'sqlite' ? ['organization_id', 'facility_id'] : 'assignment_facility_org_fk');
            $table->foreign(['organization_id', 'grower_id', 'facility_id'], 'assignment_facility_id_fk')
                ->references(['organization_id', 'grower_id', 'id'])->on('operational_sites')->cascadeOnDelete();
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->dropColumn('box_farm_code');
        });
    }
};
