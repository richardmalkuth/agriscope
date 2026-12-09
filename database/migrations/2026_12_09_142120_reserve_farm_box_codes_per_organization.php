<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $farm = (int) DB::table('operational_site_types')->where('name', 'Farm')->soleValue('id');
        $numericCode = DB::getDriverName() === 'sqlite' ? "code GLOB '[0-9][0-9][0-9]'" : "code ~ '^[0-9]{3}$'";
        DB::statement("CREATE UNIQUE INDEX sites_org_box_code ON operational_sites (organization_id, COALESCE(box_farm_code, code)) WHERE operational_site_type_id = {$farm} AND (box_farm_code IS NOT NULL OR {$numericCode})");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX sites_org_box_code');
    }
};
