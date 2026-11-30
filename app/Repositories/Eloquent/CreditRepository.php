<?php

namespace App\Repositories\Eloquent;

use App\Enums\StatutOperation;
use App\Models\Credit;
use App\Models\Decaissement;
use App\Models\Degagement;
use App\Models\Engagement;
use App\Models\LigneBudgetaire;
use App\Models\Mandatement;
use App\Models\Mobilisation;
use App\Models\PositionCredit;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;

class CreditRepository implements CreditRepositoryInterface
{
    public function position(int $ligneId, int $sourceId): PositionCredit
    {
        return PositionCredit::firstOrCreate(['ligne_budgetaire_id' => $ligneId, 'source_id' => $sourceId]);
    }

    public function creditEnVigueur(int $ligneId, int $sourceId): string
    {
        $ligne = LigneBudgetaire::with('ptba')->findOrFail($ligneId);
        $q = Credit::where('ligne_budgetaire_id', $ligneId)->where('source_id', $sourceId);
        if ($ligne->ptba_id) {
            $version = $ligne->ptba->version_en_vigueur_id;
            if (! $version) {
                return '0.00';
            }
            $q->where('ptba_version_id', $version);
        } else {
            $q->whereNull('ptba_version_id');
        }

        return Argent::str($q->sum('montant') ?: '0');
    }

    public function engageActif(array $positionIds, ?int $saufEngagement = null): string
    {
        $q = Engagement::whereIn('position_credit_id', $positionIds)->whereIn('statut', StatutOperation::ACTIFS)
            ->when($saufEngagement, fn ($q) => $q->where('id', '!=', $saufEngagement));

        return $this->netDe($q);
    }

    public function engageActifMarche(int $marcheId, ?int $saufEngagement = null): string
    {
        return $this->netDe(Engagement::where('marche_id', $marcheId)->whereIn('statut', StatutOperation::ACTIFS)
            ->when($saufEngagement, fn ($q) => $q->where('id', '!=', $saufEngagement)));
    }

    public function engageActifTdr(int $tdrId, ?int $saufEngagement = null): string
    {
        return $this->netDe(Engagement::where('tdr_id', $tdrId)->whereIn('statut', StatutOperation::ACTIFS)
            ->when($saufEngagement, fn ($q) => $q->where('id', '!=', $saufEngagement)));
    }

    public function avancement(string $colonne, array $ids): array
    {
        if (! in_array($colonne, ['tdr_id', 'marche_id'], true)) {
            throw new \InvalidArgumentException('Élément d\'exécution inconnu.');
        }
        $resultat = array_fill_keys($ids, ['engage' => '0.00', 'mandate' => '0.00', 'paye' => '0.00']);
        if (! $ids) {
            return $resultat;
        }
        // Chaque requête part de l'engagement : la portée d'organisation s'y applique.
        $base = fn () => Engagement::query()->whereIn('engagements.'.$colonne, $ids);
        $ajouter = function ($requete, string $montant, string $mesure, bool $retrancher = false) use (&$resultat, $colonne) {
            foreach ($requete->toBase()->groupBy('engagements.'.$colonne)->selectRaw("engagements.$colonne as cle, SUM($montant) as total")->get() as $l) {
                $total = Argent::str((string) $l->total);
                $resultat[$l->cle][$mesure] = $retrancher ? Argent::moins($resultat[$l->cle][$mesure], $total) : Argent::plus($resultat[$l->cle][$mesure], $total);
            }
        };
        $ajouter($base()->where('engagements.statut', 'valide'), 'engagements.montant', 'engage');
        $ajouter($base()->join('degagements as d', 'd.engagement_id', '=', 'engagements.id')->where('engagements.statut', 'valide')->where('d.statut', 'valide'), 'd.montant', 'engage', true);
        $ajouter($base()->join('mandatements as m', 'm.engagement_id', '=', 'engagements.id')->where('m.statut', 'valide'), 'm.montant', 'mandate');
        $ajouter($base()->join('mandatements as m', 'm.engagement_id', '=', 'engagements.id')->join('decaissements as p', 'p.mandatement_id', '=', 'm.id')->where('p.statut', 'confirme'), 'p.montant', 'paye');

        return $resultat;
    }

    private function netDe($requeteEngagements): string
    {
        $brut = $this->somme(clone $requeteEngagements);
        $degage = $this->somme(Degagement::where('statut', 'valide')->whereIn('engagement_id', (clone $requeteEngagements)->select('id')));

        return Argent::moins($brut, $degage);
    }

    public function degage(int $engagementId, array $statuts = ['valide'], ?int $sauf = null): string
    {
        return $this->somme(Degagement::where('engagement_id', $engagementId)->whereIn('statut', $statuts)
            ->when($sauf, fn ($q) => $q->where('id', '!=', $sauf)));
    }

    public function mandate(int $engagementId, ?int $sauf = null, ?array $statuts = null): string
    {
        return $this->somme(Mandatement::where('engagement_id', $engagementId)->whereIn('statut', $statuts ?? StatutOperation::ACTIFS)
            ->when($sauf, fn ($q) => $q->where('id', '!=', $sauf)));
    }

    public function paye(int $mandatId, ?int $sauf = null, ?array $statuts = null): string
    {
        return $this->somme(Decaissement::where('mandatement_id', $mandatId)->whereIn('statut', $statuts ?? StatutOperation::ACTIFS)
            ->when($sauf, fn ($q) => $q->where('id', '!=', $sauf)));
    }

    /** SUM d'une colonne DECIMAL : MySQL retourne une chaîne exacte. */
    private function somme($requete): string
    {
        return Argent::str((string) ($requete->toBase()->sum('montant') ?: '0'));
    }
}
