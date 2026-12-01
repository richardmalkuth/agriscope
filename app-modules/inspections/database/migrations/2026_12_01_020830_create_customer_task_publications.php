<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_task_publications', function (Blueprint $table) {
            $table->foreignId('corrective_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('operational_site_id');
            $table->primary(['customer_id', 'corrective_task_id']);
            $table->foreign(['customer_id', 'operational_site_id'], 'task_publication_site')
                ->references(['customer_id', 'operational_site_id'])->on('customer_site_publications')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::drop('customer_task_publications');
    }
};
