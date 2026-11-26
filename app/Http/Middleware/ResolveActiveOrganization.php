<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveActiveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $id = $request->session()->get('active_organization_id');
        $organization = $user && is_int($id) ? $user->selectableOrganizations()->find($id) : null;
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
