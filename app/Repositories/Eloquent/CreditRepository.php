<?php

namespace App\Repositories\Eloquent;

use App\Models\Credit;
use App\Models\Evenement;
use App\Models\LigneBudgetaire;
use App\Models\Operation;
use App\Models\PositionCredit;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;

class CreditRepository implements CreditRepositoryInterface
{
    /** Type de phase → mesure de suivi. */
    public const MESURES = ['engagement' => 'engage', 'ordonnancement' => 'mandate', 'decaissement' => 'paye'];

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

    /** Événements qui pèsent sur un plafond : validés, ou en attente s'ils augmentent le montant. */
    public static function reservant($requete)
    {
        return $requete->where(fn ($q) => $q->where('evenements.statut', 'valide')
            ->orWhere(fn ($q) => $q->where('evenements.statut', 'en_attente')->where('evenements.montant', '>', 0)));
    }

    public function consomme(array $positionIds, ?int $saufOperation = null): string
    {
        if (! $positionIds) {
            return '0.00';
        }
        // Position = ligne de la dépense × source de l'événement.
        $requete = Evenement::where('evenements.type_phase', 'decaissement')
            ->when($saufOperation, fn ($q) => $q->where('evenements.operation_id', '!=', $saufOperation))
            ->whereExists(fn ($q) => $q->from('positions_credit as p')->join('operations as o', 'o.ligne_budgetaire_id', '=', 'p.ligne_budgetaire_id')
                ->whereColumn('o.id', 'evenements.operation_id')->whereColumn('p.source_id', 'evenements.source_id')->whereIn('p.id', $positionIds));

        return $this->somme(self::reservant($requete));
    }

    public function consommeSur(string $colonne, int $id, ?int $saufOperation = null): string
    {
        $this->exigerColonne($colonne);
        $operations = Operation::where($colonne, $id)->when($saufOperation, fn ($q) => $q->where('id', '!=', $saufOperation))->select('id');

        return $this->somme(self::reservant(Evenement::where('type_phase', 'decaissement')->whereIn('operation_id', $operations)));
    }

    public function dependances(string $colonne, int $id): bool
    {
        $this->exigerColonne($colonne);

        // Identifiants d'abord (requête simple), puis agrégat limité à une ligne : pas de EXISTS sur un GROUP BY.
        $operations = Operation::where($colonne, $id)->pluck('id')->all();
        if (! $operations) {
            return false;
        }

        return Evenement::query()->whereIn('operation_id', $operations)->whereIn('statut', ['valide', 'en_attente'])
            ->select('operation_id')->toBase()->groupBy('operation_id', 'ordre_phase')->havingRaw('SUM(montant) <> 0')
            ->limit(1)->get()->isNotEmpty();
    }

    public function avancement(string $colonne, array $ids): array
    {
        $this->exigerColonne($colonne);
        $resultat = array_fill_keys($ids, ['engage' => '0.00', 'mandate' => '0.00', 'paye' => '0.00']);
        if (! $ids) {
            return $resultat;
        }
        // La requête part de l'événement : la portée d'organisation s'y applique.
        $lignes = Evenement::query()->join('operations as o', 'o.id', '=', 'evenements.operation_id')
            ->whereIn('o.'.$colonne, $ids)->where('evenements.statut', 'valide')->whereIn('evenements.type_phase', array_keys(self::MESURES))
            ->toBase()->groupBy('o.'.$colonne, 'evenements.type_phase')
            ->selectRaw("o.$colonne as cle, evenements.type_phase as type, SUM(evenements.montant) as total")->get();
        foreach ($lignes as $l) {
            $resultat[$l->cle][self::MESURES[$l->type]] = Argent::str((string) $l->total);
        }

        return $resultat;
    }

    public function parOperation(array $ids, ?array $sourceIds = null): array
    {
        $resultat = array_fill_keys($ids, ['engage' => '0.00', 'mandate' => '0.00', 'paye' => '0.00']);
        if (! $ids) {
            return $resultat;
        }
        foreach (Evenement::whereIn('operation_id', $ids)->where('statut', 'valide')->whereIn('type_phase', array_keys(self::MESURES))
            ->when($sourceIds !== null, fn ($q) => $q->whereIn('source_id', $sourceIds))->toBase()
            ->groupBy('operation_id', 'type_phase')->selectRaw('operation_id, type_phase, SUM(montant) as total')->get() as $l) {
            $resultat[$l->operation_id][self::MESURES[$l->type_phase]] = Argent::str((string) $l->total);
        }

        return $resultat;
    }

    private function exigerColonne(string $colonne): void
    {
        if (! in_array($colonne, ['tdr_id', 'marche_id'], true)) {
            throw new \InvalidArgumentException('Élément d\'exécution inconnu.');
        }
    }

    /** SUM d'une colonne DECIMAL : MySQL retourne une chaîne exacte. */
    private function somme($requete): string
    {
        return Argent::str((string) ($requete->toBase()->sum('evenements.montant') ?: '0'));
    }
}
