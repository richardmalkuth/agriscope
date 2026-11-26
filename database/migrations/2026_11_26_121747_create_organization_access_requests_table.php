<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->json('requestable_roles')->nullable();
        });
        Schema::table('audit_events', function (Blueprint $table) {
            $table->json('details')->nullable();
        });

        Schema::create('organization_access_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('requested_role');
            $table->string('status')->default('pending');
            $table->string('granted_role')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status']);
            $table->index('user_id');
        });
        DB::statement("CREATE UNIQUE INDEX access_requests_one_pending ON organization_access_requests (organization_id, user_id) WHERE status = 'pending'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('organization_access_requests');
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('requestable_roles'));
        Schema::table('audit_events', fn (Blueprint $table) => $table->dropColumn('details'));
    }
};
