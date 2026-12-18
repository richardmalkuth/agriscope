<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class PlatformUserController extends Controller
{
    public function index(): Response
    {
        $users = User::withTrashed()->with('organizations:id,name')->orderBy('name')->orderBy('id')
            ->simplePaginate(25, ['id', 'name', 'email', 'email_verified_at', 'two_factor_confirmed_at', 'two_factor_secret', 'deleted_at']);
        $ids = $users->getCollection()->modelKeys();
        $systemIds = DB::table('system_administrators')->whereIn('user_id', $ids)->pluck('user_id')->flip();
        $roles = DB::table('model_has_roles as assignment')->join('roles', 'roles.id', '=', 'assignment.role_id')
            ->where('assignment.model_type', (new User)->getMorphClass())->whereIn('assignment.model_id', $ids)
            ->where(fn (Builder $query) => $query->whereNull('roles.organization_id')
                ->orWhereColumn('roles.organization_id', 'assignment.organization_id'))
            ->orderBy('roles.name')->get(['assignment.model_id', 'assignment.organization_id', 'roles.name'])
            ->groupBy(['model_id', 'organization_id']);

        $rows = $users->getCollection()->map(function (User $user) use ($roles, $systemIds): array {
            $system = $systemIds->has($user->id);

            return [
                ...$user->only('id', 'name', 'email'), 'systemAdministrator' => $system,
                'disabled' => $user->trashed(),
                'systemActive' => ! $user->trashed() && $system && $user->hasVerifiedEmail()
                    && (! config('fortify.two_factor_enabled') || $user->hasEnabledTwoFactorAuthentication()),
                'organizations' => $user->organizations->sortBy('name')->values()->map(fn (Organization $org): array => [
                    'name' => $org->name, 'roles' => $roles->get($user->id)?->get($org->id)?->pluck('name') ?? [],
                ]),
            ];
        });

        return Inertia::render('platform-users', ['users' => $rows, 'page' => $users->currentPage(), 'hasMore' => $users->hasMorePages()]);
    }

    public function disable(Request $request, int $userId): RedirectResponse
    {
        abort_if($request->user()->id === $userId, 403);
        $user = User::withTrashed()->findOrFail($userId);
        if (! $user->trashed()) {
            $user->delete();
        }

        return back();
    }

    public function enable(int $userId): RedirectResponse
    {
        $user = User::withTrashed()->findOrFail($userId);
        if ($user->trashed()) {
            $user->restore();
        }

        return back();
    }

    public function show(int $userId): Response
    {
        $user = User::withTrashed()->findOrFail($userId);
        $memberships = $user->organizations()->orderBy('name')->get();
        $previousTeam = getPermissionsTeamId();
        try {
            $access = $memberships->map(function (Organization $org) use ($user): array {
                setPermissionsTeamId($org->id);
                $roles = Role::query()->whereIn('id', $user->roles()->select('roles.id')->getQuery())
                    ->with('permissions')->orderBy('name')->get();

                return [
                    'name' => $org->name,
                    'roles' => $roles->map(fn ($role): array => ['name' => $role->name,
                        'permissions' => $role->permissions->pluck('name')->sort()->values()]),
                    'direct' => $user->permissions()->orderBy('name')->pluck('name'),
                ];
            });
        } finally {
            setPermissionsTeamId($previousTeam);
        }

        return Inertia::render('platform-user-access', [
            'account' => [...$user->only('id', 'name', 'email'), 'verified' => $user->hasVerifiedEmail(),
                'twoFactor' => $user->requiresSensitiveActionCode(), 'systemAdministrator' => $user->isSystemAdministrator()],
            'organizations' => $access,
        ]);
    }
}
