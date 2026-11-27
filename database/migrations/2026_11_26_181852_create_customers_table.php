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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->index(['organization_id', 'name', 'id']);
        });

        $permission = Permission::findOrCreate('customers.manage', 'web');
        Role::where('guard_name', 'web')->where('name', 'Organization Administrator')
            ->eachById(fn (Role $role) => $role->givePermissionTo($permission));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Permission::where('guard_name', 'web')->where('name', 'customers.manage')->first()?->delete();
        Schema::dropIfExists('customers');
    }
};
