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
        Schema::create('operational_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('operational_site_id');
            $table->foreign(['organization_id', 'operational_site_id'])->references(['organization_id', 'id'])->on('operational_sites');
            $table->foreignId('reported_by')->constrained('users');
            $table->string('category');
            $table->string('severity');
            $table->text('description');
            $table->timestamps();
            $table->index(['organization_id', 'id']);
        });
        Schema::table('audit_events', function (Blueprint $table) {
            $table->foreignId('operational_issue_id')->nullable()->constrained();
            $table->index(['organization_id', 'operational_issue_id', 'id'], 'audit_issue_history');
        });
        Schema::create('corrective_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operational_issue_id')->constrained();
            $table->foreignId('assignee_id')->constrained('users');
            $table->text('required_action');
            $table->date('due_date');
            $table->string('status')->default('Open');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['operational_issue_id', 'id']);
        });
        $work = Permission::findOrCreate('inspection.work', 'web');
        $manage = Permission::findOrCreate('inspection.manage-tasks', 'web');
        $view = Permission::findOrCreate('inspection.view', 'web');
        Role::where('guard_name', 'web')->whereIn('name', ['Operations Manager', 'Organization Administrator', 'Data Encoder'])
            ->eachById(function (Role $role) use ($work, $manage, $view) {
                $role->givePermissionTo($work, $view);
                if ($role->name === 'Operations Manager') {
                    $role->givePermissionTo($manage);
                }
            });
    }

    public function down(): void
    {
        Schema::drop('corrective_tasks');
        Schema::table('audit_events', function (Blueprint $table) {
            $table->dropIndex('audit_issue_history');
            $table->dropConstrainedForeignId('operational_issue_id');
        });
        Schema::drop('operational_issues');
        Role::where('guard_name', 'web')->where('name', 'Data Encoder')->eachById(fn (Role $role) => $role->revokePermissionTo('inspection.view'));
        Permission::where('guard_name', 'web')->whereIn('name', ['inspection.work', 'inspection.manage-tasks'])->get()->each->delete();
    }
};
