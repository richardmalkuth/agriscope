<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_product_specifications', function (Blueprint $table) {
            $table->unique(['organization_id', 'id'], 'cps_tenant_id');
        });
        Schema::create('production_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained();
            foreach (['farm_id', 'facility_id'] as $field) {
                $table->foreignId($field);
                $table->foreign(['organization_id', $field])->references(['organization_id', 'id'])->on('operational_sites');
            }
            $table->string('batch_delivery_receipt_number', 64);
            $table->date('production_date');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('import_id')->nullable()->constrained('workbook_import_runs')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'farm_id', 'batch_delivery_receipt_number'], 'production_receipt');
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'farm_id', 'production_date']);
        });
        Schema::create('production_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('production_batch_id');
            $table->foreignId('customer_product_specification_id');
            $table->unsignedBigInteger('quantity');
            $table->timestamps();
            $table->foreign(['organization_id', 'production_batch_id'], 'batch_item_parent')->references(['organization_id', 'id'])->on('production_batches')->cascadeOnDelete();
            $table->foreign(['organization_id', 'customer_product_specification_id'], 'batch_item_product')->references(['organization_id', 'id'])->on('customer_product_specifications');
            $table->unique(['production_batch_id', 'customer_product_specification_id'], 'batch_line');
        });
        Schema::create('demo_activity_runs', function (Blueprint $table) {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('activity');
            $table->date('activity_date');
            $table->timestamp('created_at');
            $table->primary(['organization_id', 'activity', 'activity_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_activity_runs');
        Schema::dropIfExists('production_batch_items');
        Schema::dropIfExists('production_batches');
        Schema::table('customer_product_specifications', fn (Blueprint $table) => $table->dropUnique('cps_tenant_id'));
    }
};
