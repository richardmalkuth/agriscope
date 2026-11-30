<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_specifications', function (Blueprint $table) {
            $table->unique(['organization_id', 'id'], 'specification_tenant_key');
        });
        Schema::create('weekly_production_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained();
            $table->foreignId('farm_id');
            $table->foreignId('commodity_id')->constrained();
            $table->unsignedSmallInteger('iso_year');
            $table->unsignedTinyInteger('iso_week');
            $table->foreignId('product_specification_id');
            $table->string('grade');
            $table->unsignedBigInteger('produced_boxes')->nullable();
            $table->timestamps();
            $table->foreign(['organization_id', 'farm_id'])->references(['organization_id', 'id'])->on('operational_sites');
            $table->foreign(['organization_id', 'product_specification_id'], 'weekly_spec_tenant_fk')->references(['organization_id', 'id'])->on('product_specifications');
            $table->unique(['organization_id', 'iso_year', 'iso_week', 'farm_id', 'commodity_id', 'product_specification_id', 'grade'], 'weekly_production_key');
        });
    }

    public function down(): void
    {
        Schema::drop('weekly_production_records');
        Schema::table('product_specifications', fn (Blueprint $table) => $table->dropUnique('specification_tenant_key'));
    }
};
