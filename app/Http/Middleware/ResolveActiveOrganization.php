<?php

namespace App\Http\Middleware;

use App\Actions\EnrollDemoRegistrant;
use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveActiveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->pending_demo_enrollment && $user->hasVerifiedEmail()) {
            app(EnrollDemoRegistrant::class)->handle($user);
        }
        $id = $request->session()->get('active_organization_id');
        $organization = $user && is_int($id) ? $user->selectableOrganizations()->find($id) : null;
        if ($id === null && $user?->hasVerifiedEmail()) {
            $organization = $user->organizations()->where('demo_key', Organization::PUBLIC_DEMO)->first();
            if ($organization) {
                $request->session()->put('active_organization_id', $organization->id);
            }
        }
        if (! $organization) {
            $request->session()->forget('active_organization_id');
        }

        $request->attributes->set('activeOrganization', $organization);
        setPermissionsTeamId($organization?->getKey());
        $user?->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $next($request);
        } finally {
            setPermissionsTeamId(null);
            $user?->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
