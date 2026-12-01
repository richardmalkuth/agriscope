<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('customer_id');
            $table->foreignId('operational_site_id');
            $table->foreignId('submitted_by')->constrained('users');
            $table->text('description');
            $table->text('response')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users');
            $table->timestampTz('responded_at')->nullable();
            $table->timestamps();
            $table->foreign(['organization_id', 'customer_id'])->references(['organization_id', 'id'])->on('customers');
            $table->foreign(['organization_id', 'operational_site_id'])->references(['organization_id', 'id'])->on('operational_sites');
            $table->index(['organization_id', 'customer_id', 'operational_site_id', 'id'], 'feedback_customer_sites');
            $table->index(['organization_id', 'id']);
        });
        $permission = Permission::findOrCreate('customer-feedback.respond', 'web');
        Role::where('guard_name', 'web')->whereIn('name', ['Operations Manager', 'Organization Administrator'])->eachById(fn (Role $role) => $role->givePermissionTo($permission));
    }

    public function down(): void
    {
        Permission::where('guard_name', 'web')->where('name', 'customer-feedback.respond')->first()?->delete();
        Schema::drop('customer_feedback');
    }
};
