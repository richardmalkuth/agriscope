<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Organization;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('demo_role')->nullable();
            $table->string('company_name')->nullable();
        });
        foreach (Organization::all() as $organization) {
            app(ConfigureOrganizationRoles::class)->handle($organization);
        }

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['demo_role', 'company_name']);
        });
    }
};
