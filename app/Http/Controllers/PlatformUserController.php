<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class PlatformUserController extends Controller
{
    public function index(): Response
    {
        $users = User::query()->with('organizations:id,name')->orderBy('name')->orderBy('id')
            ->simplePaginate(25, ['id', 'name', 'email', 'email_verified_at', 'two_factor_confirmed_at', 'two_factor_secret']);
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
                'systemActive' => $system && $user->hasVerifiedEmail() && $user->hasEnabledTwoFactorAuthentication(),
                'organizations' => $user->organizations->sortBy('name')->values()->map(fn (Organization $org): array => [
                    'name' => $org->name, 'roles' => $roles->get($user->id)?->get($org->id)?->pluck('name') ?? [],
                ]),
            ];
        });

        return Inertia::render('platform-users', ['users' => $rows, 'page' => $users->currentPage(), 'hasMore' => $users->hasMorePages()]);
    }

    public function show(int $userId): Response
    {
        $user = User::findOrFail($userId);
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
                'twoFactor' => $user->hasEnabledTwoFactorAuthentication(), 'systemAdministrator' => $user->isSystemAdministrator()],
            'organizations' => $access,
        ]);
    }
}
