<?php

namespace App\Http\Middleware;

use App\Support\Audit\Journal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * « Qui a fait quoi et quand » : toute action d'un utilisateur connecté laisse au moins une entrée au journal.
 * - Écriture (POST, PUT, PATCH, DELETE) : les modèles journalisent déjà leurs changements, avec anciennes et
 *   nouvelles valeurs. Si aucune entrée n'a été écrite (action refusée, traitement sans modèle journalisé),
 *   une entrée « requête » note la route, le résultat et le code HTTP.
 * - Lecture : seuls les exports et téléchargements sont journalisés (une fois : un export déjà tracé par son
 *   contrôleur n'est pas noté deux fois).
 * Placé après ContexteOrganisation : l'organisation courante est encore connue à la sortie.
 */
class JournaliserActions
{
    /** Routes de lecture qui sortent des données de l'application. */
    private const SORTIES = [
        'ptbas.excel' => 'export', 'tdrs.pdf' => 'export', 'imports.modele' => 'telechargement',
        'pieces.show' => 'telechargement',
    ];

    /** Pas d'entrée « requête » : la connexion et la déconnexion sont journalisées par AuthController. */
    private const IGNOREES = ['deconnexion'];

    public function handle(Request $request, Closure $next): Response
    {
        Journal::debuterRequete();
        $reponse = $next($request);

        $user = $request->user();
        $nom = $request->route()?->getName();
        if (! $user || in_array($nom, self::IGNOREES, true)) {
            return $reponse;
        }
        $code = $reponse->getStatusCode();

        if (! $request->isMethodSafe()) {
            if (Journal::ecritures() === 0 && ($code < 400 || $code === 403)) {
                $session = $request->hasSession() ? $request->session() : null;
                $erreur = $session?->get('erreur') ?? ($session?->has('errors') ? 'saisie invalide' : null);
                Journal::tracer($code === 403 ? 'acces_refuse' : 'requete', null, null, array_filter([
                    'resultat' => match (true) {
                        $code === 403 => 'refusé (droits)',
                        $erreur !== null => 'refusé : '.mb_substr((string) $erreur, 0, 250),
                        default => 'effectué',
                    },
                    'code_http' => $code,
                    'parametres' => $this->parametres($request) ?: null,
                ]));
            }
        } elseif ($code < 400 && Journal::ecritures() === 0 && ($action = $this->sortie($request, $nom))) {
            Journal::tracer($action, null, null, array_filter(['parametres' => $this->parametres($request) ?: null, 'format' => $request->query('format')]));
        }

        return $reponse;
    }

    private function sortie(Request $request, ?string $nom): ?string
    {
        if ($nom === 'etats.show') {
            return in_array($request->query('format'), ['excel', 'pdf', 'xlsx', 'csv'], true) ? 'export' : null;
        }

        return self::SORTIES[$nom] ?? null;
    }

    /** Paramètres de route (identifiants), jamais le contenu du formulaire. */
    private function parametres(Request $request): array
    {
        return collect($request->route()?->parameters() ?? [])
            ->map(fn ($v) => is_object($v) && method_exists($v, 'getKey') ? $v->getKey() : (is_scalar($v) ? $v : null))
            ->filter(fn ($v) => $v !== null)->all();
    }
}
