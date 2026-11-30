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
        Schema::table('organization_memberships', function (Blueprint $table) {
            $table->boolean('portal_only')->default(false);
        });
        Schema::table('organization_invitations', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable();
            $table->json('site_ids')->nullable();
        });
        Schema::table('organization_invitations', function (Blueprint $table) {
            $table->foreign(['organization_id', 'customer_id'])->references(['organization_id', 'id'])->on('customers')->cascadeOnDelete();
        });
        Schema::create('customer_users', function (Blueprint $table) {
            $table->foreignId('organization_id');
            $table->foreignId('customer_id');
            $table->foreignId('user_id');
            $table->string('role');
            $table->json('site_ids');
            $table->primary(['customer_id', 'user_id']);
            $table->foreign(['organization_id', 'customer_id'])->references(['organization_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->foreign(['organization_id', 'user_id'])->references(['organization_id', 'user_id'])->on('organization_memberships')->cascadeOnDelete();
        });
        Schema::create('customer_site_publications', function (Blueprint $table) {
            $table->foreignId('organization_id');
            $table->foreignId('customer_id');
            $table->foreignId('grower_id');
            $table->foreignId('operational_site_id');
            $table->primary(['customer_id', 'operational_site_id']);
            $table->foreign(['organization_id', 'customer_id'])->references(['organization_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->foreign(['customer_id', 'grower_id'])->references(['customer_id', 'grower_id'])->on('customer_grower')->cascadeOnDelete();
            $table->foreign(['organization_id', 'operational_site_id'])->references(['organization_id', 'id'])->on('operational_sites')->cascadeOnDelete();
        });
        foreach (DB::table('organizations')->pluck('id') as $organizationId) {
            foreach (['Customer Administrator', 'Customer Operational Site User', 'Customer Viewer'] as $role) {
                DB::table('roles')->insertOrIgnore(['organization_id' => $organizationId, 'name' => $role, 'guard_name' => 'web',
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('organization_invitations')->whereNotNull('customer_id')->delete();
        DB::table('organization_memberships')->where('portal_only', true)->delete();
        DB::table('roles')->whereNotNull('organization_id')->whereIn('name', ['Customer Administrator', 'Customer Operational Site User', 'Customer Viewer'])->delete();
        Schema::table('organization_memberships', function (Blueprint $table) {
            $table->dropColumn('portal_only');
        });
        Schema::dropIfExists('customer_site_publications');
        Schema::dropIfExists('customer_users');
        Schema::table('organization_invitations', function (Blueprint $table) {
            $table->dropForeign(['organization_id', 'customer_id']);
        });
        Schema::table('organization_invitations', function (Blueprint $table) {
            $table->dropColumn(['customer_id', 'site_ids']);
        });
    }
};
