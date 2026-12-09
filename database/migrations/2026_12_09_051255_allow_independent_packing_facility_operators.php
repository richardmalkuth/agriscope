<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $facility = (int) DB::table('operational_site_types')->where('name', 'Packing Facility')->soleValue('id');
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->foreignId('grower_id')->nullable()->change();
        });
        DB::statement("CREATE UNIQUE INDEX sites_facility_org_code ON operational_sites (organization_id, code) WHERE operational_site_type_id = {$facility}");
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::statement("CREATE TRIGGER sites_require_grower_{$event} BEFORE {$event} ON operational_sites WHEN NEW.grower_id IS NULL AND NEW.operational_site_type_id <> {$facility} BEGIN SELECT RAISE(ABORT, 'Grower required'); END");
            }
        } else {
            DB::statement("ALTER TABLE operational_sites ADD CONSTRAINT sites_require_grower CHECK (grower_id IS NOT NULL OR operational_site_type_id = {$facility})");
        }
    }

    public function down(): void
    {
        if (DB::table('operational_sites')->whereNull('grower_id')->exists()) {
            throw new RuntimeException('Assign operators to independent facilities before rolling back.');
        }
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER sites_require_grower_INSERT');
            DB::statement('DROP TRIGGER sites_require_grower_UPDATE');
        } else {
            DB::statement('ALTER TABLE operational_sites DROP CONSTRAINT sites_require_grower');
        }
        DB::statement('DROP INDEX sites_facility_org_code');
        Schema::table('operational_sites', function (Blueprint $table) {
            $table->foreignId('grower_id')->nullable(false)->change();
        });
    }
};
