<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $entry = Permission::findOrCreate('production.enter', 'web');
        $view = Permission::findOrCreate('production.view', 'web');
        Role::where('guard_name', 'web')->whereIn('name', ['Organization Administrator', 'Operations Manager'])->eachById(fn (Role $role) => $role->givePermissionTo($entry));
        $previous = getPermissionsTeamId();
        try {
            foreach (DB::table('organizations')->pluck('id') as $id) {
                setPermissionsTeamId($id);
                Role::findOrCreate('Data Encoder', 'web')->givePermissionTo($entry, $view);
            }
        } finally {
            setPermissionsTeamId($previous);
        }
    }

    public function down(): void
    {
        Permission::where('guard_name', 'web')->where('name', 'production.enter')->first()?->delete();
        Role::where('guard_name', 'web')->where('name', 'Data Encoder')->eachById(fn (Role $role) => $role->delete());
    }
};
