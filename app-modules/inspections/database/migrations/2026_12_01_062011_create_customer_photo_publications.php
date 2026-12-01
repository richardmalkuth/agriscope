<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_photo_publications', function (Blueprint $table) {
            $table->foreignId('customer_id');
            $table->foreignId('corrective_task_id');
            $table->foreignId('audit_event_id')->constrained('task_completion_photos', 'audit_event_id')->cascadeOnDelete();
            $table->primary(['customer_id', 'audit_event_id']);
            $table->foreign(['customer_id', 'corrective_task_id'], 'photo_publication_task')
                ->references(['customer_id', 'corrective_task_id'])->on('customer_task_publications')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::drop('customer_photo_publications');
    }
};
