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
        Schema::table('production_batch_items', fn (Blueprint $table) => $table->unique(['organization_id', 'id'], 'batch_item_org'));
        Schema::create('production_batch_edits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('item_id');
            $table->foreign(['organization_id', 'item_id'])->references(['organization_id', 'id'])->on('production_batch_items')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->unsignedBigInteger('previous_boxes');
            $table->unsignedBigInteger('new_boxes');
            $table->timestamp('created_at');
            $table->index(['organization_id', 'item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('production_batch_edits');
        Schema::table('production_batch_items', fn (Blueprint $table) => $table->dropUnique('batch_item_org'));
    }
};
