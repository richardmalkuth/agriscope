<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('product_specifications')->exists()) {
            throw new RuntimeException('Migrate the legacy item catalog to reviewed brand and pack specifications before replacing its item numbers.');
        }
        Schema::table('product_specifications', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'code']);
            $table->dropColumn(['code', 'description']);
            $table->string('brand');
            $table->decimal('nominal_box_weight_kg', 6, 2);
            $table->unsignedInteger('packs_per_box')->nullable(false)->change();
            $table->string('pack_type')->nullable(false)->change();
            $table->unique(['organization_id', 'brand', 'grade', 'pack_type', 'packs_per_box', 'nominal_box_weight_kg'], 'spec_identity');
        });
        Schema::create('markets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unique(['organization_id', 'name']);
            $table->unique(['organization_id', 'id']);
        });
        Schema::create('customer_product_specifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            foreach (['product_specification_id' => 'product_specifications', 'customer_id' => 'customers', 'market_id' => 'markets'] as $column => $parent) {
                $table->foreignId($column);
                $table->foreign(['organization_id', $column], 'cps_'.$column.'_fk')->references(['organization_id', 'id'])->on($parent);
            }
            $table->unique(['organization_id', 'product_specification_id', 'customer_id', 'market_id'], 'cps_identity');
        });
    }

    public function down(): void
    {
        if (DB::table('product_specifications')->exists()) {
            throw new RuntimeException('Legacy item numbers cannot be recovered from brand and pack specifications.');
        }
        Schema::dropIfExists('customer_product_specifications');
        Schema::dropIfExists('markets');
        Schema::table('product_specifications', function (Blueprint $table) {
            $table->dropUnique('spec_identity');
            $table->dropColumn(['brand', 'nominal_box_weight_kg']);
            $table->string('code');
            $table->string('description');
            $table->unique(['organization_id', 'code']);
            $table->unsignedInteger('packs_per_box')->nullable()->change();
            $table->string('pack_type')->nullable()->change();
        });
    }
};
