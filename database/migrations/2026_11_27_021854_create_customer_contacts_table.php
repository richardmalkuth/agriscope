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
        Schema::table('customers', function (Blueprint $table) {
            $table->unique(['organization_id', 'id']);
        });
        Schema::create('customer_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('customer_id');
            $table->string('name');
            $table->string('email');
            $table->timestamps();
            $table->foreign(['organization_id', 'customer_id'])
                ->references(['organization_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->index(['organization_id', 'customer_id', 'name', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_contacts');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'id']);
        });
    }
};
