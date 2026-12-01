<?php

namespace Modules\Inspections\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class RequireInspectionAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === (int) $request->route('organizationId'), 404);
        Gate::authorize('viewOperationalIssues', $organization);

        return $next($request);
    }
}
