<?php

namespace App\Services\Ptba;

use App\Enums\StatutPtba;
use App\Enums\TypeElement;
use App\Models\Exercice;
use App\Models\Ptba;
use App\Models\PtbaVersion;
use App\Models\User;
use App\Services\ProjetService;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vie d'un PTBA : créé en cours, saisissable à tout moment, sans validation. Le budget initial peut être figé
 * pour être comparé au budget actualisé.
 */
class PtbaService
{
    public function __construct(private readonly StructurePtbaService $structure, private readonly ProjetService $projets) {}

    private function dates(array $d, Exercice $exercice): array
    {
        $debut = Carbon::parse($d['date_debut'] ?? $exercice->date_debut);
        $fin = Carbon::parse($d['date_fin'] ?? $exercice->date_fin);
        RegleMetier::si($fin->lt($debut) || $debut->lt($exercice->date_debut) || $fin->gt($exercice->date_fin),
            'La période du PTBA doit être comprise dans l\'exercice '.$exercice->annee.'.');

        return ['date_debut' => $debut->toDateString(), 'date_fin' => $fin->toDateString()];
    }

    public function creer(array $d, User $user): Ptba
    {
        Droits::exiger($user, 'ptba.saisir', (int) $d['direction_id']);
        $exercice = Exercice::findOrFail($d['exercice_id']);
        RegleMetier::si(in_array($exercice->statut, ['cloture', 'archive'], true), 'L\'exercice '.$exercice->annee.' est clôturé.');

        return DB::transaction(function () use ($d, $exercice, $user) {
            $this->projets->exigerExerciceLibre(($d['projet_id'] ?? null) ?: null, $exercice->id);
            $ptba = Ptba::create($this->dates($d, $exercice) + [
                'exercice_id' => $exercice->id, 'direction_id' => $d['direction_id'], 'responsable_id' => $d['responsable_id'],
                'code' => $d['code'], 'intitule' => $d['intitule'], 'statut' => StatutPtba::EnCours, 'projet_id' => ($d['projet_id'] ?? null) ?: null,
                'financement_partiel_autorise' => (bool) ($d['financement_partiel_autorise'] ?? false), 'cree_par' => $user->id,
            ]);
            $this->projets->exigerCoherence($ptba, true);
            $version = PtbaVersion::create(['ptba_id' => $ptba->id, 'numero' => 1, 'type' => 'initiale', 'statut' => 'en_vigueur', 'budget_total' => '0', 'saisi_par' => $user->id]);
            $ptba->update(['version_en_vigueur_id' => $version->id]);

            return $ptba;
        });
    }

    public function modifier(Ptba $ptba, array $d, User $user): void
    {
        Droits::exiger($user, 'ptba.saisir', $ptba->direction_id);
        RegleMetier::si($ptba->statut !== StatutPtba::EnCours, 'Un PTBA clôturé ou archivé ne se modifie plus.');
        Droits::exiger($user, 'ptba.saisir', (int) $d['direction_id']);
        $exercice = Exercice::findOrFail($d['exercice_id'] ?? $ptba->exercice_id);
        RegleMetier::si($exercice->id !== $ptba->exercice_id && $ptba->aDesSaisies(), 'L\'exercice ne change plus : des dépenses sont saisies sur ce PTBA.');
        $projet = array_key_exists('projet_id', $d) ? (($d['projet_id'] ?? null) ?: null) : $ptba->projet_id;
        DB::transaction(function () use ($ptba, $d, $exercice, $projet) {
            $p = Ptba::whereKey($ptba->id)->lockForUpdate()->firstOrFail();
            $rattachement = $projet !== null && ((int) $projet !== $p->projet_id || $exercice->id !== $p->exercice_id);
            $this->projets->exigerExerciceLibre($projet ? (int) $projet : null, $exercice->id, $p->id);
            $p->update($this->dates($d, $exercice) + [
                'exercice_id' => $exercice->id, 'direction_id' => $d['direction_id'], 'responsable_id' => $d['responsable_id'],
                'code' => $d['code'], 'intitule' => $d['intitule'], 'projet_id' => $projet,
                'financement_partiel_autorise' => (bool) ($d['financement_partiel_autorise'] ?? false),
            ]);
            $this->projets->exigerCoherence($p, $rattachement);
        });
        $ptba->refresh();
    }

    /** Photo de référence du budget, prise une seule fois ; le PTBA reste saisissable ensuite. */
    public function figerBudgetInitial(Ptba $ptba, User $user): PtbaVersion
    {
        Droits::exiger($user, 'ptba.saisir', $ptba->direction_id);

        return DB::transaction(function () use ($ptba, $user) {
            $p = Ptba::whereKey($ptba->id)->lockForUpdate()->firstOrFail();
            RegleMetier::si($p->statut !== StatutPtba::EnCours, 'Le budget initial se fige sur un PTBA en cours.');
            RegleMetier::si($p->budgetInitial() !== null, 'Le budget initial de ce PTBA est déjà figé.');
            $courante = $p->versionEnVigueur()->firstOrFail();
            RegleMetier::si(! $courante->elements()->whereHas('element', fn ($q) => $q->where('type', TypeElement::Activite->value))->exists(),
                'Saisissez au moins une activité avant de figer le budget initial.');
            $photo = PtbaVersion::create([
                'ptba_id' => $p->id, 'numero' => 0, 'type' => 'photo_initiale', 'statut' => 'figee',
                'budget_total' => $courante->budget_total, 'saisi_par' => $user->id, 'valide_le' => now(),
            ]);
            $this->structure->copier($courante, $photo);
            Journal::tracer('budget_initial_fige', $p, null, ['budget_total' => $courante->budget_total]);

            return $photo;
        });
    }

    public function changerStatut(Ptba $ptba, StatutPtba $cible, User $user, ?string $motif = null): void
    {
        Droits::exiger($user, 'ptba.cloturer', $ptba->direction_id);
        DB::transaction(function () use ($ptba, $cible, $motif) {
            $p = Ptba::whereKey($ptba->id)->lockForUpdate()->firstOrFail();
            RegleMetier::si(! $p->statut->peutPasserA($cible), 'Transition interdite : « '.$p->statut->label().' » vers « '.$cible->label().' ».');
            RegleMetier::si($p->statut === StatutPtba::Cloture && $cible === StatutPtba::EnCours && blank($motif), 'La réouverture doit être motivée.');
            $p->update(['statut' => $cible]);
            Journal::tracer('changement_statut_ptba', $p, null, ['statut' => $cible->value], $motif);
        });
    }

    /** Duplication vers un autre exercice : structure et prévisions, jamais les dépenses ni les réalisations. */
    public function dupliquer(Ptba $source, Exercice $exercice, string $code, User $user): Ptba
    {
        Droits::exiger($user, 'ptba.saisir', $source->direction_id);
        RegleMetier::si(Ptba::where('code', $code)->exists(), 'Le code « '.$code.' » existe déjà.');
        $version = $source->versionCourante();

        return DB::transaction(function () use ($source, $version, $exercice, $code, $user) {
            $copie = $this->creer([
                'exercice_id' => $exercice->id, 'direction_id' => $source->direction_id, 'responsable_id' => $source->responsable_id,
                'code' => $code, 'intitule' => $source->intitule, 'financement_partiel_autorise' => $source->financement_partiel_autorise,
            ], $user);
            $cible = $copie->versionCourante();
            $this->structure->dupliquer($version, $cible, $exercice->annee - $source->exercice->annee);
            $cible->update(['budget_total' => $version->budget_total]);
            Journal::tracer('duplication', $copie, null, ['source' => $source->code]);

            return $copie;
        });
    }
}
