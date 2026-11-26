<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_access_requests', function (Blueprint $table) {
            $table->renameColumn('requested_role', 'description');
        });
        DB::table('organization_access_requests')->where('status', 'pending')->update(['status' => 'closed', 'updated_at' => now()]);
        Schema::create('organization_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('email')->index();
            $table->string('role');
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_invitations');
        DB::table('organization_access_requests')->where('status', 'pending')->update(['status' => 'closed', 'updated_at' => now()]);
        Schema::table('organization_access_requests', function (Blueprint $table) {
            $table->renameColumn('description', 'requested_role');
        });
    }
};
