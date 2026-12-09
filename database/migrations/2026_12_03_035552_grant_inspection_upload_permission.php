<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $upload = Permission::findOrCreate('inspection.upload', 'web');
        Role::where('guard_name', 'web')->whereIn('name', ['Operations Manager', 'Organization Administrator'])
            ->eachById(fn (Role $role) => $role->givePermissionTo($upload));
    }

    public function down(): void
    {
        Permission::whereName('inspection.upload')->where('guard_name', 'web')->first()?->delete();
    }
};
