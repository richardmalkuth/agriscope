<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->json('enabled_workflows')->default('[]');
        });

        foreach (['production.view', 'inspection.view', 'customer-feedback.view'] as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            Role::where('guard_name', 'web')->whereIn('name', ['Organization Administrator', 'Operations Manager'])
                ->eachById(fn (Role $role) => $role->givePermissionTo($permission));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Permission::where('guard_name', 'web')
            ->whereIn('name', ['production.view', 'inspection.view', 'customer-feedback.view'])
            ->eachById(fn (Permission $permission) => $permission->delete());

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('enabled_workflows');
        });
    }
};
