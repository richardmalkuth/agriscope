<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('registered_email_addresses', function (Blueprint $table) {
            $table->char('fingerprint', 64)->primary();
        });
        foreach (DB::table('users')->select('id', 'email')->lazyById() as $user) {
            DB::table('registered_email_addresses')->insertOrIgnore([
                'fingerprint' => hash('sha256', Str::lower((string) $user->email)),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('registered_email_addresses');
    }
};
