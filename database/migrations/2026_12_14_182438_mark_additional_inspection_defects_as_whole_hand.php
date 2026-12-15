<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CODES = ['SGRT', 'UC', 'OC'];

    public function up(): void
    {
        DB::table('inspection_defects')->whereIn('code', self::CODES)
            ->update(['counts_all_fingers' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('inspection_defects')->whereIn('code', self::CODES)
            ->update(['counts_all_fingers' => false, 'updated_at' => now()]);
    }
};
