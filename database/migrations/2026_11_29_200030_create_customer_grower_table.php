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
        Schema::create('customer_grower', function (Blueprint $table) {
            $table->foreignId('organization_id');
            $table->foreignId('customer_id');
            $table->foreignId('grower_id');
            $table->primary(['customer_id', 'grower_id']);
            $table->index(['organization_id', 'grower_id']);
            $table->foreign(['organization_id', 'customer_id'])->references(['organization_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->foreign(['organization_id', 'grower_id'])->references(['organization_id', 'id'])->on('growers')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_grower');
    }
};
