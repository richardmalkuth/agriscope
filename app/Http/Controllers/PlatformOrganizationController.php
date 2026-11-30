<?php

namespace App\Http\Controllers;

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlatformOrganizationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('platform-organizations', [
            'organizations' => Organization::orderBy('name')->get(['id', 'name', 'enabled_workflows']),
            'workflows' => Organization::WORKFLOWS,
            'created' => $request->session()->get('organizationCreated'),
        ]);
    }

    public function edit(int $organizationId): Response
    {
        return Inertia::render('organization-edit', [
            'organization' => Organization::findOrFail($organizationId, ['id', 'name', 'enabled_workflows']),
            'workflows' => Organization::WORKFLOWS,
        ]);
    }

    public function updateWorkflow(Request $request, int $organizationId, string $workflow): RedirectResponse
    {
        abort_unless(isset(Organization::WORKFLOWS[$workflow]), 404);
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');

        DB::transaction(function () use ($request, $organizationId, $workflow, $enabled): void {
            $organization = Organization::lockForUpdate()->findOrFail($organizationId);
            $workflows = $organization->enabled_workflows;
            if (in_array($workflow, $workflows, true) === $enabled) {
                return;
            }

            $organization->enabled_workflows = $enabled
                ? [...$workflows, $workflow]
                : array_values(array_diff($workflows, [$workflow]));
            $organization->save();
            DB::table('audit_events')->insert([
                'organization_id' => $organizationId, 'user_id' => $request->user()->id,
                'action' => $enabled ? 'workflow.enabled' : 'workflow.disabled', 'occurred_at' => now(),
                'details' => json_encode(['workflow' => $workflow], JSON_THROW_ON_ERROR),
            ]);
        });

        return to_route('platform.organizations.index');
    }

    public function store(Request $request, ConfigureOrganizationRoles $configureRoles): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:organizations,name'],
            'administrator_email' => ['required', 'email', 'max:255'],
        ]);
        DB::transaction(function () use ($request, $configureRoles, $data): void {
            $admin = User::where('email', $data['administrator_email'])->whereNotNull('email_verified_at')->lockForUpdate()->first();
            if (! $admin) {
                throw ValidationException::withMessages(['administrator_email' => 'Enter the email of an existing verified user.']);
            }

            $organization = Organization::create(['name' => $data['name']]);
            $configureRoles->handle($organization, $admin);
            DB::table('audit_events')->insert([
                'organization_id' => $organization->id, 'user_id' => $request->user()->id,
                'action' => 'organization.provisioned', 'occurred_at' => now(),
                'details' => json_encode(['administrator_id' => $admin->id, 'granted_role' => 'Organization Administrator'], JSON_THROW_ON_ERROR),
            ]);
        });

        return to_route('platform.organizations.index')->with('organizationCreated', $data['name']);
    }
}
