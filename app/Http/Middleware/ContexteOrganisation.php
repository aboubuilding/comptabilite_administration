<?php

namespace App\Http\Middleware;

use App\Models\AccesAssistance;
use App\Support\Tenancy\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Fixe l'organisation courante à partir du compte connecté, avant la liaison des modèles aux routes. */
class ContexteOrganisation
{
    public function handle(Request $request, Closure $next)
    {
        Tenant::oublier();
        $user = $request->user();

        if ($user) {
            if (! $user->actif || (! $user->est_super_admin && $user->organisation?->statut !== 'active')) {
                Auth::logout();
                $request->session()->invalidate();

                return redirect()->route('connexion')->withErrors(['email' => 'Ce compte ou son organisation est inactif.']);
            }
            if ($user->est_super_admin) {
                $this->assistance($request);
            } else {
                Tenant::definir($user->organisation_id);
            }
        }

        try {
            return $next($request);
        } finally {
            Tenant::oublier();
        }
    }

    /** Accès du Super Administrateur : uniquement sur autorisation temporaire de l'organisation, en lecture seule. */
    private function assistance(Request $request): void
    {
        $id = $request->session()->get('assistance_id');
        if (! $id) {
            return;
        }
        // Table cloisonnée lue hors contexte, volontairement, pour vérifier l'autorisation.
        $acces = AccesAssistance::withoutGlobalScope('organisation')->find($id);
        if (! $acces || ! $acces->actif()) {
            $request->session()->forget('assistance_id');

            return;
        }
        Tenant::definir($acces->organisation_id, true);
        if (! $request->isMethodSafe() && ! $request->routeIs('deconnexion', 'plateforme.assistance.quitter')) {
            abort(403, 'Accès d\'assistance en lecture seule.');
        }
    }
}
