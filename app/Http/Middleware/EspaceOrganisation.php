<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\Tenant;
use Closure;
use Illuminate\Http\Request;

/** Pages d'une organisation : exigent un contexte. */
class EspaceOrganisation
{
    public function handle(Request $request, Closure $next)
    {
        if (Tenant::id() === null) {
            return $request->user()?->est_super_admin
                ? redirect()->route('plateforme.organisations.index')
                : abort(403);
        }

        return $next($request);
    }
}
