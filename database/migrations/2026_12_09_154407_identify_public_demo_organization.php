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
        Schema::table('organizations', fn (Blueprint $table) => $table->string('demo_key')->nullable()->unique());
        Schema::table('users', fn (Blueprint $table) => $table->boolean('pending_demo_enrollment')->default(false));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('pending_demo_enrollment'));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropUnique(['demo_key']));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('demo_key'));
    }
};
