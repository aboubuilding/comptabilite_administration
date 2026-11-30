<?php

namespace App\Services;

use App\Enums\StatutOperation;
use App\Models\Avenant;
use App\Models\ElementVersion;
use App\Models\Exercice;
use App\Models\Ptba;
use App\Models\PtbaElement;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\LigneBudgetaire;
use App\Models\Livrable;
use App\Models\Marche;
use App\Models\MarcheEtape;
use App\Models\User;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Services\Ptba\EnveloppeComposante;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\References;
use App\Support\RegleMetier;
use Illuminate\Support\Facades\DB;

/** Marchés, contrats et bons de commande : passation, avenants, livrables, factures (D9). */
class MarcheService
{
    public function __construct(private readonly CreditRepositoryInterface $credits, private readonly EnveloppeComposante $enveloppes) {}

    /** Verrou du PTBA de l'activité (avant celui du marché), pour surveiller l'enveloppe de la composante. */
    private function verrouillerPtbaDe(?int $activite): ?Ptba
    {
        return $activite ? Ptba::whereKey(PtbaElement::findOrFail($activite)->ptba_id)->lockForUpdate()->first() : null;
    }

    private function montant(mixed $saisie, string $libelle = 'Le montant'): string
    {
        $m = Argent::normaliser($saisie);
        RegleMetier::si($m === null || ! Argent::positif($m), $libelle.' doit être un nombre positif.');

        return $m;
    }

    private function verrouiller(Marche $marche): Marche
    {
        return Marche::whereKey($marche->id)->lockForUpdate()->firstOrFail();
    }

    private function exigerVivant(Marche $marche): void
    {
        RegleMetier::si(in_array($marche->statut, ['solde', 'resilie', 'annule'], true), 'Le marché est « '.Marche::STATUTS[$marche->statut].' » : plus de saisie.');
    }

    public function enregistrer(array $d, User $user, ?Marche $marche = null): Marche
    {
        Droits::exiger($user, 'marches.gerer');
        Fournisseur::findOrFail($d['fournisseur_id']);
        $ligne = ! empty($d['ligne_budgetaire_id']) ? LigneBudgetaire::with('ptba')->findOrFail($d['ligne_budgetaire_id']) : null;
        $champs = array_intersect_key($d, array_flip(['objet', 'type', 'mode_passation', 'exercice_id', 'fournisseur_id', 'date_signature', 'date_debut', 'date_fin']));
        $champs['ligne_budgetaire_id'] = $ligne?->id;
        $champs['activite_element_id'] = $this->activite(($d['activite_element_id'] ?? null) ?: null, $ligne, (int) $d['exercice_id']);
        $champs['montant'] = $this->montant($d['montant']);

        return DB::transaction(function () use ($champs, $user, $marche) {
            $ptba = $this->verrouillerPtbaDe($champs['activite_element_id']);
            if (! $marche) {
                $annee = (int) Exercice::findOrFail($champs['exercice_id'])->annee;
                $nouveau = Marche::create($champs + ['reference' => References::suivante('MAR', $annee), 'statut' => 'preparation', 'cree_par' => $user->id]);
                if ($ptba) {
                    $this->enveloppes->exigerPourActivite($ptba->versionCourante(), $nouveau->activite_element_id);
                }

                return $nouveau;
            }
            $m = $this->verrouiller($marche);
            $this->exigerVivant($m);
            $engage = $this->credits->engageActifMarche($m->id);
            if (Argent::positif($engage)) {
                RegleMetier::si((int) $champs['fournisseur_id'] !== $m->fournisseur_id, 'Le titulaire ne change plus : des engagements sont liés.');
                RegleMetier::si(! Argent::egal($champs['montant'], $m->montant), 'Des engagements sont liés : modifiez le montant par avenant.');
                RegleMetier::si($champs['activite_element_id'] !== $m->activite_element_id, 'L\'activité du marché ne change plus : des engagements sont liés.');
            }
            $surveiller = $champs['activite_element_id'] !== $m->activite_element_id || Argent::superieur($champs['montant'], $m->montant);
            $m->update($champs);
            if ($ptba && $surveiller) {
                $this->enveloppes->exigerPourActivite($ptba->versionCourante(), $m->activite_element_id);
            }

            return $m;
        });
    }

    /** Activité dont le marché est un élément d'exécution : choisie, ou déduite de la ligne budgétaire. */
    private function activite(?int $choisie, ?LigneBudgetaire $ligne, int $exerciceId): ?int
    {
        $deLaLigne = $ligne?->ptba ? ElementVersion::activiteDe($ligne->ptba->version_en_vigueur_id, $ligne->ptba_element_id) : null;
        if (! $choisie) {
            return $deLaLigne;
        }
        $element = PtbaElement::findOrFail($choisie);
        $ptba = Ptba::findOrFail($element->ptba_id);
        RegleMetier::si($element->type !== 'activite' || ElementVersion::activiteDe($ptba->version_en_vigueur_id, $element->id) !== $element->id,
            'Choisissez une activité d\'un PTBA en vigueur.');
        RegleMetier::si($ptba->exercice_id !== $exerciceId, 'L\'activité choisie ne relève pas de l\'exercice du marché.');
        RegleMetier::si($ligne && $deLaLigne !== $element->id, 'La ligne budgétaire ne relève pas de l\'activité choisie.');

        return $element->id;
    }

    public function changerStatut(Marche $marche, string $cible, ?string $motif, User $user): void
    {
        Droits::exiger($user, 'marches.gerer');
        DB::transaction(function () use ($marche, $cible, $motif) {
            $m = $this->verrouiller($marche);
            RegleMetier::si(! in_array($cible, Marche::TRANSITIONS[$m->statut], true), 'Transition interdite depuis « '.Marche::STATUTS[$m->statut].' ».');
            if (in_array($cible, ['annule', 'resilie'], true)) {
                RegleMetier::si(blank($motif), 'Un motif est obligatoire.');
                RegleMetier::si($cible === 'annule' && Argent::positif($this->credits->engageActifMarche($m->id)), 'Annulation impossible : des engagements actifs sont liés au marché.');
            }
            $m->update(['statut' => $cible, 'motif_statut' => $motif]);
        });
    }

    /** Étapes de passation franchies dans l'ordre, en dates croissantes. */
    public function etape(Marche $marche, array $d, User $user): MarcheEtape
    {
        Droits::exiger($user, 'marches.gerer');

        return DB::transaction(function () use ($marche, $d, $user) {
            $m = $this->verrouiller($marche);
            $this->exigerVivant($m);
            $derniere = $m->etapes()->get()->last();
            $numero = ($derniere->numero ?? 0) + 1;
            RegleMetier::si($numero > count(MarcheEtape::NUMEROS), 'Toutes les étapes de passation sont enregistrées.');
            RegleMetier::si($derniere && $d['date_etape'] < $derniere->date_etape->toDateString(), 'La date doit suivre celle de l\'étape précédente.');
            RegleMetier::si($d['date_etape'] > today()->toDateString(), 'La date ne peut pas être future.');
            $etape = MarcheEtape::create(['marche_id' => $m->id, 'numero' => $numero, 'date_etape' => $d['date_etape'], 'reference' => $d['reference'] ?? null, 'observation' => $d['observation'] ?? null, 'user_id' => $user->id]);
            if ($numero === 3 && $m->statut === 'preparation') {
                $m->update(['statut' => 'attribue']);
            }
            if ($numero === 4 && $m->statut === 'attribue') {
                $m->update(['statut' => 'execution']);
            }

            return $etape;
        });
    }

    public function avenant(Marche $marche, array $d, User $user): Avenant
    {
        Droits::exiger($user, 'marches.gerer');
        $montant = Argent::normaliser($d['montant']);
        RegleMetier::si($montant === null || Argent::cmp($montant, 0) === 0, 'Le montant de l\'avenant doit être non nul.');

        return DB::transaction(function () use ($marche, $d, $user, $montant) {
            $ptba = $this->verrouillerPtbaDe($marche->activite_element_id);
            $m = $this->verrouiller($marche);
            $this->exigerVivant($m);
            $nouveau = Argent::plus($m->plafond(), $montant);
            $engage = $this->credits->engageActifMarche($m->id);
            RegleMetier::si(Argent::superieur($engage, $nouveau), 'L\'avenant ramènerait le marché sous le montant engagé ('.Argent::format($engage).').');
            RegleMetier::si(! Argent::positif($nouveau), 'Le montant du marché deviendrait nul ou négatif.');
            $avenant = Avenant::create(['marche_id' => $m->id, 'numero' => $d['numero'], 'montant' => $montant, 'date_avenant' => $d['date_avenant'], 'motif' => $d['motif'], 'cree_par' => $user->id]);
            if ($ptba && Argent::positif($montant)) {
                $this->enveloppes->exigerPourActivite($ptba->versionCourante(), $m->activite_element_id);
            }

            return $avenant;
        });
    }

    public function ajouterLivrable(Marche $marche, array $d, User $user): Livrable
    {
        Droits::exiger($user, 'marches.gerer');
        $this->exigerVivant($marche);

        return Livrable::create(['marche_id' => $marche->id, 'intitule' => $d['intitule'], 'date_prevue' => $d['date_prevue'] ?? null, 'statut' => 'attendu']);
    }

    /** Enregistre (ou corrige) la remise d'un livrable. */
    public function remettreLivrable(Livrable $l, string $date, User $user): void
    {
        Droits::exiger($user, 'marches.gerer');
        $l->update(['statut' => 'remis', 'date_remise' => $date, 'remis_par' => $user->id, 'motif_rejet' => null]);
    }

    public function ajouterFacture(Marche $marche, array $d, User $user): Facture
    {
        Droits::exiger($user, 'marches.gerer');
        $montant = $this->montant($d['montant']);

        return DB::transaction(function () use ($marche, $d, $user, $montant) {
            $m = $this->verrouiller($marche);
            $this->exigerVivant($m);
            RegleMetier::si(Facture::where('marche_id', $m->id)->where('numero', $d['numero'])->exists(), 'Ce numéro de facture existe déjà sur ce marché.');
            $cumul = Argent::plus(Argent::somme($m->factures()->where('statut', 'enregistree')->pluck('montant')), $montant);
            RegleMetier::si(Argent::superieur($cumul, $m->plafond()), 'Le cumul des factures dépasserait le montant du marché ('.Argent::format($m->plafond()).').');

            return Facture::create(['marche_id' => $m->id, 'numero' => $d['numero'], 'date_facture' => $d['date_facture'], 'montant' => $montant, 'statut' => 'enregistree', 'cree_par' => $user->id]);
        });
    }

    public function annulerFacture(Facture $f, string $motif, User $user): void
    {
        Droits::exiger($user, 'marches.gerer');
        RegleMetier::si($f->statut === 'annulee', 'Facture déjà annulée.');
        RegleMetier::si($f->mandatements()->whereIn('statut', StatutOperation::ACTIFS)->exists(), 'Un mandat actif s\'appuie sur cette facture.');
        $f->update(['statut' => 'annulee', 'motif_annulation' => $motif]);
    }
}
