<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        Schema::create('operational_site_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
        });
        DB::table('operational_site_types')->insert([['name' => 'Farm'], ['name' => 'Packing Facility']]);

        Schema::create('operational_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('operational_site_type_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'name', 'id']);
        });

        $permission = Permission::findOrCreate('operational-sites.manage', 'web');
        Role::where('guard_name', 'web')->where('name', 'Organization Administrator')
            ->eachById(fn (Role $role) => $role->givePermissionTo($permission));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Permission::where('guard_name', 'web')->where('name', 'operational-sites.manage')->first()?->delete();
        Schema::dropIfExists('operational_sites');
        Schema::dropIfExists('operational_site_types');
    }
};
