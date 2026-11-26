<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('platform_administrators', 'system_administrators');
    }

    public function down(): void
    {
        Schema::rename('system_administrators', 'platform_administrators');
    }
};
