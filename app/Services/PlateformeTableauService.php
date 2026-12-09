<?php

namespace App\Services;

use App\Models\Evenement;
use App\Models\JournalAudit;
use App\Models\Operation;
use App\Models\Organisation;
use App\Models\Ptba;
use App\Models\User;
use App\Services\Reporting\SituationService;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Collection;

/**
 * Tableau de bord de la plateforme (administrateur général) : organisations par statut, exécution consolidée et par
 * organisation, activité récente. Chaque organisation est lue dans son propre contexte (isolation par organisation) ;
 * les taux de l'ensemble sont calculés sur les montants cumulés, jamais en moyenne de taux (règle non négociable n° 7).
 */
class PlateformeTableauService
{
    public function __construct(private readonly SituationService $situation) {}

    public function construire(): array
    {
        $organisations = Organisation::withCount('users')->orderBy('nom')->get();
        $toutes = collect();
        $parOrganisation = [];
        foreach ($organisations->whereIn('statut', Organisation::STATUTS_ACCESSIBLES) as $o) {
            $parOrganisation[] = Tenant::pour($o->id, function () use ($o, &$toutes) {
                $lignes = $this->situation->lignes(['exercice_id' => null]);
                $toutes = $toutes->concat($lignes);

                return [
                    'organisation' => $o, 'totaux' => $this->situation->totaux($lignes), 'ptbas' => Ptba::count(), 'depenses' => Operation::count(),
                    'en_attente' => Evenement::where('statut', 'en_attente')->count(),
                    'utilisateurs_actifs' => User::where('organisation_id', $o->id)->where('actif', true)->count(),
                ];
            });
        }
        $depuis = now()->subDays(7);
        $journal = fn (string $action) => JournalAudit::where('action', $action)->where('created_at', '>=', $depuis)->count();

        return [
            'par_statut' => collect(Organisation::STATUTS)->map(fn ($libelle, $cle) => $organisations->where('statut', $cle)->count())->all(),
            'a_approuver' => $organisations->where('statut', 'en_attente')->values(),
            'organisations' => $parOrganisation,
            'totaux' => $this->situation->totaux($toutes),
            'activite' => [
                'connexions' => $journal('connexion'), 'echecs' => $journal('echec_connexion'),
                'actions_administrateur' => JournalAudit::where('par_administrateur_general', true)->where('created_at', '>=', $depuis)->count(),
                'entrees' => $journal('entree_organisation'),
            ],
            'recent' => $this->recent(),
        ];
    }

    private function recent(): Collection
    {
        return JournalAudit::with(['utilisateur', 'organisation'])->where('par_administrateur_general', true)->latest('id')->limit(8)->get();
    }
}
