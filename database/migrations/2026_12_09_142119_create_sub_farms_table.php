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
        Schema::create('sub_farms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farm_id')->constrained('operational_sites')->restrictOnDelete();
            $table->string('name');
            $table->string('code', 64)->nullable();
            $table->unique(['farm_id', 'code']);
            $table->timestampTz('archived_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sub_farms');
    }
};
