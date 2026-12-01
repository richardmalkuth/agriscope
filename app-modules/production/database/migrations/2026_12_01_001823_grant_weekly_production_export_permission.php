<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('production.export', 'web');
        Role::where('guard_name', 'web')->whereIn('name', ['Organization Administrator', 'Operations Manager'])
            ->eachById(fn (Role $role) => $role->givePermissionTo($permission));
    }

    public function down(): void
    {
        Permission::where('guard_name', 'web')->where('name', 'production.export')->first()?->delete();
    }
};
