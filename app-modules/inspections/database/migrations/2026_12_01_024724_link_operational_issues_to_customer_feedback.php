<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operational_issues', function (Blueprint $table) {
            $table->foreignId('source_feedback_id')->nullable()->unique()->constrained('customer_feedback');
        });
    }

    public function down(): void
    {
        Schema::table('operational_issues', function (Blueprint $table) {
            $table->dropUnique(['source_feedback_id']);
            $table->dropConstrainedForeignId('source_feedback_id');
        });
    }
};
