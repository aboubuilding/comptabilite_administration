<?php

namespace App\Services;

use App\Models\Exercice;
use App\Models\Projet;
use App\Models\Ptba;
use App\Models\User;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Projets PIP. Règles :
 * - un projet a au plus un PTBA par exercice ; un PTBA sans projet est « hors projet » ;
 * - l'exercice d'un PTBA rattaché chevauche la période du projet ;
 * - la somme des budgets en vigueur de ses PTBA ne dépasse jamais son coût total (dépassement bloqué).
 * Verrous : le PTBA d'abord (StructurePtbaService, PtbaService), puis le projet.
 */
class ProjetService
{
    public function enregistrer(array $d, User $user, ?Projet $projet = null): Projet
    {
        Droits::exiger($user, 'projets.gerer');
        $cout = Argent::normaliser($d['cout_total'] ?? null);
        RegleMetier::si($cout === null || ! Argent::positif($cout), 'Le coût total doit être un montant strictement positif.');
        $debut = Carbon::parse($d['date_debut']);
        $fin = Carbon::parse($d['date_fin']);
        RegleMetier::si($fin->lt($debut), 'La date de fin précède la date de début.');
        $champs = [
            'code' => trim($d['code']), 'intitule' => trim($d['intitule']), 'description' => $d['description'] ?? null,
            'rubrique_pip_id' => $d['rubrique_pip_id'] ?? null, 'direction_id' => $d['direction_id'] ?? null,
            'date_debut' => $debut->toDateString(), 'date_fin' => $fin->toDateString(), 'cout_total' => $cout,
        ];

        return DB::transaction(function () use ($champs, $user, $projet, $cout) {
            RegleMetier::si(Projet::where('code', $champs['code'])->when($projet, fn ($q) => $q->whereKeyNot($projet->id))->exists(),
                'Le code « '.$champs['code'].' » est déjà utilisé par un autre projet.');
            if (! $projet) {
                return Projet::create($champs + ['statut' => 'en_cours', 'cree_par' => $user->id]);
            }
            $p = Projet::whereKey($projet->id)->lockForUpdate()->firstOrFail();
            RegleMetier::si(! $p->enCours(), 'Un projet clôturé ne se modifie plus : rouvrez-le d\'abord.');
            $programme = $p->budgetProgramme();
            RegleMetier::si(Argent::superieur($programme, $cout),
                'Le coût total ('.Argent::format($cout).') ne peut pas descendre sous le budget déjà programmé dans ses PTBA ('.Argent::format($programme).').');
            foreach ($p->ptbas()->with('exercice')->get() as $ptba) {
                RegleMetier::si(! self::chevauche($ptba->exercice, $champs['date_debut'], $champs['date_fin']),
                    'Le PTBA '.$ptba->code.' (exercice '.$ptba->exercice->annee.') sortirait de la période du projet.');
            }
            $p->update($champs);

            return $p;
        });
    }

    public function changerStatut(Projet $projet, string $statut, string $motif, User $user): void
    {
        Droits::exiger($user, 'projets.gerer');
        RegleMetier::si(! array_key_exists($statut, Projet::STATUTS), 'Statut inconnu.');
        RegleMetier::si(mb_strlen(trim($motif)) < 5, 'Le changement de statut doit être motivé.');
        DB::transaction(function () use ($projet, $statut, $motif) {
            $p = Projet::whereKey($projet->id)->lockForUpdate()->firstOrFail();
            RegleMetier::si($p->statut === $statut, 'Le projet est déjà « '.Projet::STATUTS[$statut].' ».');
            // Le motif est enregistré avec le statut : le journal garde l'un et l'autre (anciennes et nouvelles valeurs).
            $p->update(['statut' => $statut, 'motif_statut' => trim($motif)]);
        });
    }

    /**
     * Contrôle d'un PTBA rattaché à un projet, dans la transaction qui a verrouillé le PTBA.
     * $rattachement : le PTBA vient d'être (re)rattaché, le projet doit alors être en cours.
     */
    public function exigerCoherence(Ptba $ptba, bool $rattachement = false): void
    {
        if (! $ptba->projet_id) {
            return;
        }
        $projet = Projet::whereKey($ptba->projet_id)->lockForUpdate()->first();
        RegleMetier::si($projet === null, 'Projet introuvable dans votre organisation.');
        RegleMetier::si($rattachement && ! $projet->enCours(), 'Le projet '.$projet->code.' est clôturé : on n\'y rattache plus de PTBA.');
        $exercice = Exercice::findOrFail($ptba->exercice_id);
        RegleMetier::si(! self::chevauche($exercice, $projet->date_debut->toDateString(), $projet->date_fin->toDateString()),
            'L\'exercice '.$exercice->annee.' est hors de la période du projet '.$projet->code.' ('.$projet->date_debut->format('d/m/Y').' – '.$projet->date_fin->format('d/m/Y').').');
        RegleMetier::si(Ptba::where('projet_id', $projet->id)->where('exercice_id', $exercice->id)->whereKeyNot($ptba->id)->exists(),
            'Le projet '.$projet->code.' a déjà un PTBA pour cet exercice.');
        $total = $projet->budgetProgramme();
        RegleMetier::si(Argent::superieur($total, $projet->cout_total),
            'Coût total du projet '.$projet->code.' dépassé : ses PTBA totaliseraient '.Argent::format($total).' pour un coût total de '.Argent::format($projet->cout_total).'.');
    }

    /** Avant l'écriture du PTBA : un seul PTBA par projet et par exercice (message clair plutôt que la contrainte unique). */
    public function exigerExerciceLibre(?int $projetId, int $exerciceId, ?int $saufPtba = null): void
    {
        if (! $projetId) {
            return;
        }
        $autre = Ptba::where('projet_id', $projetId)->where('exercice_id', $exerciceId)->when($saufPtba, fn ($q, $id) => $q->whereKeyNot($id))->first();
        RegleMetier::si($autre !== null, 'Le projet '.Projet::whereKey($projetId)->value('code').' a déjà un PTBA pour cet exercice ('.$autre?->code.').');
    }

    private static function chevauche(Exercice $exercice, string $debut, string $fin): bool
    {
        return $exercice->date_debut->toDateString() <= $fin && $exercice->date_fin->toDateString() >= $debut;
    }
}
