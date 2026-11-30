<?php

namespace App\Services;

use App\Models\Credit;
use App\Models\Exercice;
use App\Models\LigneBudgetaire;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Support\Facades\DB;

/** Lignes budgétaires hors PTBA : leurs crédits s'appliquent dès l'enregistrement, jamais sous le montant engagé. */
class LigneHorsService
{
    public function __construct(private readonly CreditRepositoryInterface $credits) {}

    public function enregistrer(array $d, User $user, ?LigneBudgetaire $ligne = null): LigneBudgetaire
    {
        $direction = ($d['direction_id'] ?? null) ?: null;
        Droits::exiger($user, 'hors_ptba.gerer', $direction);
        $montants = [];
        foreach ($d['credits'] ?? [] as $sourceId => $montant) {
            if (blank($montant)) {
                continue;
            }
            $m = Argent::normaliser($montant);
            RegleMetier::si($m === null || Argent::cmp($m, 0) < 0, 'Montant de crédit invalide.');
            SourceFinancement::findOrFail($sourceId);
            $montants[(int) $sourceId] = $m;
        }
        RegleMetier::si($montants === [], 'Saisissez au moins un crédit par source.');

        return DB::transaction(function () use ($d, $user, $ligne, $direction, $montants) {
            if ($ligne) {
                $ligne = LigneBudgetaire::whereKey($ligne->id)->whereNull('ptba_id')->lockForUpdate()->firstOrFail();
                Droits::exiger($user, 'hors_ptba.gerer', $ligne->direction_id);
            }
            $exercice = Exercice::findOrFail($ligne->exercice_id ?? $d['exercice_id']);
            RegleMetier::si(in_array($exercice->statut, ['cloture', 'archive'], true), 'L\'exercice est clôturé.');
            RegleMetier::si(LigneBudgetaire::whereNull('ptba_id')->where('exercice_id', $exercice->id)->where('code', $d['code'])
                ->when($ligne, fn ($q) => $q->where('id', '!=', $ligne->id))->exists(), 'Ce code de ligne existe déjà pour l\'exercice.');
            $champs = ['code' => $d['code'], 'libelle' => $d['libelle'], 'categorie_depense_id' => $d['categorie_depense_id'],
                'direction_id' => $direction, 'credits_proposes' => null, 'statut' => 'validee', 'saisi_par' => $user->id];
            if ($ligne) {
                $this->exigerPlancher($ligne, $montants);
                $ligne->update($champs);
            } else {
                $ligne = LigneBudgetaire::create($champs + ['exercice_id' => $exercice->id]);
            }
            Credit::whereNull('ptba_version_id')->where('ligne_budgetaire_id', $ligne->id)->get()->each->delete();
            foreach ($montants as $sourceId => $montant) {
                Credit::create(['ptba_version_id' => null, 'ligne_budgetaire_id' => $ligne->id, 'source_id' => $sourceId, 'montant' => $montant]);
                $this->credits->position($ligne->id, $sourceId);
            }

            return $ligne;
        }, 3);
    }

    private function exigerPlancher(LigneBudgetaire $ligne, array $montants): void
    {
        foreach ($ligne->positions()->with('source')->get() as $p) {
            $engage = $this->credits->engageActif([$p->id]);
            RegleMetier::si(Argent::superieur($engage, $montants[$p->source_id] ?? '0'),
                'Source '.$p->source->code.' : les crédits passeraient sous le montant engagé ('.Argent::format($engage).').');
        }
    }
}
