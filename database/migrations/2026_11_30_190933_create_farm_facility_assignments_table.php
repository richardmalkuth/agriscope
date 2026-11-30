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
            $table->unique(['organization_id', 'grower_id', 'id'], 'sites_assignment_target');
        });
        Schema::create('farm_facility_assignments', function (Blueprint $table) {
            $table->foreignId('organization_id');
            $table->foreignId('grower_id');
            $table->foreignId('farm_id');
            $table->foreignId('facility_id');
            $table->string('packing_house_code', 64)->nullable();
            $table->string('production_ph_code', 64)->nullable();
            $table->primary(['facility_id', 'farm_id']);
            $table->index(['organization_id', 'packing_house_code', 'production_ph_code'], 'assignment_lookup');
            foreach (['farm_id', 'facility_id'] as $column) {
                $table->foreign(['organization_id', 'grower_id', $column], 'assignment_'.$column.'_fk')
                    ->references(['organization_id', 'grower_id', 'id'])->on('operational_sites')->cascadeOnDelete();
            }
        });
        DB::table('farm_facility_assignments')->insertUsing(
            ['organization_id', 'grower_id', 'facility_id', 'farm_id', 'packing_house_code', 'production_ph_code'],
            DB::table('operational_sites')->whereNotNull('paired_farm_id')
                ->select('organization_id', 'grower_id', 'id', 'paired_farm_id', 'packing_house_code', 'production_ph_code')
        );
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->dropForeign(['grower_id', 'paired_farm_id', 'code']);
        });
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->dropUnique(['paired_farm_id']);
            $table->dropIndex('sites_production_lookup');
            $table->dropColumn(['paired_farm_id', 'packing_house_code', 'production_ph_code']);
        });
    }

    public function down(): void
    {
        $assignments = DB::table('farm_facility_assignments');
        foreach (['facility_id', 'farm_id'] as $column) {
            if ((clone $assignments)->groupBy($column)->havingRaw('count(*) > 1')->exists()) {
                throw new RuntimeException('Shared assignments cannot be represented by the previous schema.');
            }
        }
        if ((clone $assignments)->join('operational_sites as f', 'f.id', '=', 'farm_id')->join('operational_sites as p', 'p.id', '=', 'facility_id')->whereColumn('f.code', '!=', 'p.code')->exists()) {
            throw new RuntimeException('Independent site codes cannot be represented by the previous schema.');
        }
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->foreignId('paired_farm_id')->nullable()->unique();
            $table->string('packing_house_code', 64)->nullable();
            $table->string('production_ph_code', 64)->nullable();
            $table->index(['organization_id', 'packing_house_code', 'production_ph_code'], 'sites_production_lookup');
            $table->foreign(['grower_id', 'paired_farm_id', 'code'])->references(['grower_id', 'id', 'code'])->on('operational_sites');
        });
        foreach ($assignments->cursor() as $assignment) {
            DB::table('operational_sites')->where('id', $assignment->facility_id)->update([
                'paired_farm_id' => $assignment->farm_id, 'packing_house_code' => $assignment->packing_house_code,
                'production_ph_code' => $assignment->production_ph_code,
            ]);
        }
        Schema::drop('farm_facility_assignments');
        Schema::table('operational_sites', fn (Blueprint $table) => $table->dropUnique('sites_assignment_target'));
    }
};
