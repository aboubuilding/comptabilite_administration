<?php

namespace App\Http\Middleware;

use App\Models\Organisation;
use App\Support\Tenancy\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Fixe l'organisation courante à partir du compte connecté, avant la liaison des modèles aux routes. */
class ContexteOrganisation
{
    /** Organisation dans laquelle l'administrateur général travaille. */
    public const SESSION = 'organisation_active';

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
                $this->organisationChoisie($request);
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

    /**
     * Administrateur général : il agit, en lecture et en écriture, dans l'organisation qu'il a choisie.
     * Chacune de ses actions est journalisée avec la mention « administrateur général ».
     */
    private function organisationChoisie(Request $request): void
    {
        $id = $request->session()->get(self::SESSION);
        if (! $id) {
            return;
        }
        if (! Organisation::whereKey($id)->whereIn('statut', Organisation::STATUTS_ACCESSIBLES)->exists()) {
            $request->session()->forget(self::SESSION);

            return;
        }
        Tenant::definir((int) $id);
    }
}
