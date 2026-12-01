<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_completion_photos', function (Blueprint $table) {
            $table->foreignId('audit_event_id')->primary()->constrained('audit_events');
            $table->string('path')->unique();
            $table->string('mime_type');
            $table->unsignedInteger('size_bytes');
        });
    }

    public function down(): void
    {
        Schema::drop('task_completion_photos');
    }
};
