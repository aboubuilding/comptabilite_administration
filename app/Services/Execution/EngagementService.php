<?php

namespace App\Services\Execution;

use App\Enums\StatutOperation;
use App\Enums\TypeElement;
use App\Models\ElementVersion;
use App\Models\Engagement;
use App\Models\Exercice;
use App\Models\Fournisseur;
use App\Models\LigneBudgetaire;
use App\Models\Mandatement;
use App\Models\Marche;
use App\Models\Ptba;
use App\Models\Tdr;
use App\Models\User;
use App\Services\ControleCredits;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Database\Eloquent\Model;

class EngagementService extends SaisieOperationService
{
    protected string $module = 'engagements';

    /** Données saisissables ; le rattachement, la hiérarchie et la direction sont déduits de la ligne. */
    private function preparer(array $d): array
    {
        $ligne = LigneBudgetaire::with(['ptba', 'exercice'])->findOrFail($d['ligne_budgetaire_id']);
        $montant = Argent::normaliser($d['montant']);
        RegleMetier::si($montant === null || ! Argent::positif($montant), 'Le montant doit être un nombre positif.');
        $fournisseur = ! empty($d['fournisseur_id']) ? Fournisseur::findOrFail($d['fournisseur_id']) : null;
        RegleMetier::si($fournisseur && ! $fournisseur->actif, 'Ce fournisseur est inactif.');
        $beneficiaire = $fournisseur?->raison_sociale ?? trim((string) ($d['beneficiaire'] ?? ''));
        RegleMetier::si($beneficiaire === '', 'Indiquez le fournisseur ou le bénéficiaire.');

        $activite = null;
        $pipParDefaut = ['inscrit' => false, 'rubrique' => null];
        if ($ligne->ptba_id && $ligne->ptba_element_id) {
            $version = $ligne->ptba->version_en_vigueur_id;
            $noeuds = ElementVersion::with('element')->where('ptba_version_id', $version)->get()->keyBy('ptba_element_id');
            for ($n = $noeuds->get($ligne->ptba_element_id); $n; $n = $noeuds->get($n->parent_element_id)) {
                if ($n->element->type === TypeElement::Activite->value) {
                    $activite = $n->ptba_element_id;
                    $pipParDefaut = ['inscrit' => $n->inscrit_pip, 'rubrique' => $n->rubrique_pip_id];
                }
            }
        }
        RegleMetier::si(! empty($d['tdr_id']) && ! empty($d['marche_id']), 'Rattachez l\'engagement à un TDR ou à un marché, pas aux deux.');
        if (! empty($d['tdr_id'])) {
            Tdr::findOrFail($d['tdr_id']);
        }
        $categorie = $ligne->ptba_id ? null : ($ligne->categorie_depense_id ?? $d['categorie_depense_id'] ?? null);
        RegleMetier::si(! $ligne->ptba_id && ! $categorie, 'Une dépense hors PTBA exige une catégorie.');
        $direction = $ligne->ptba?->direction_id ?? ($d['direction_id'] ?? null) ?: $ligne->direction_id;
        RegleMetier::si(! $direction, 'Indiquez la direction bénéficiaire.');

        // PIP et rattachement PTBA sont deux notions indépendantes.
        $inscrit = array_key_exists('inscrit_pip', $d) ? (bool) $d['inscrit_pip'] : $pipParDefaut['inscrit'];

        return [
            'rattachement' => $ligne->ptba_id ? 'ptba' : 'hors_ptba',
            'exercice_id' => $ligne->exercice_id,
            'ligne_budgetaire_id' => $ligne->id,
            'source_id' => (int) $d['source_id'],
            'position_credit_id' => $this->credits->position($ligne->id, (int) $d['source_id'])->id,
            'ptba_id' => $ligne->ptba_id,
            'activite_element_id' => $activite,
            'direction_id' => (int) $direction,
            'categorie_depense_id' => $categorie,
            'inscrit_pip' => $inscrit,
            'rubrique_pip_id' => $inscrit ? (($d['rubrique_pip_id'] ?? null) ?: $pipParDefaut['rubrique']) : null,
            'fournisseur_id' => $fournisseur?->id,
            'beneficiaire' => $beneficiaire,
            'marche_id' => ($d['marche_id'] ?? null) ?: null,
            'tdr_id' => ($d['tdr_id'] ?? null) ?: null,
            'montant' => $montant,
            'date_engagement' => $d['date_engagement'],
            'objet' => $d['objet'],
            'description' => $d['description'] ?? null,
        ];
    }

    public function creer(array $donnees, User $user): Engagement
    {
        return $this->creerUneFois(Engagement::class, $donnees['jeton'] ?? null, function () use ($donnees, $user) {
            $champs = $this->preparer($donnees);
            Droits::exiger($user, 'engagements.saisir', $champs['direction_id']);
            $engagement = new Engagement($champs + ['responsable_id' => ($donnees['responsable_id'] ?? null) ?: $user->id, 'jeton' => $donnees['jeton'] ?? null]);

            return $this->enregistrerSaisie($engagement, $user, $champs['rattachement'] === 'ptba' ? 'ENG' : 'EHP', (int) substr($champs['date_engagement'], 0, 4));
        });
    }

    public function modifier(Engagement $engagement, array $donnees, User $user): Engagement
    {
        return $this->corriger($engagement, $user, fn () => $this->preparer($donnees));
    }

    protected function verrouillerParents(Model $operation): void
    {
        if ($operation->ptba_id) {
            Ptba::whereKey($operation->ptba_id)->lockForUpdate()->first();
        }
        LigneBudgetaire::whereKey($operation->ligne_budgetaire_id)->lockForUpdate()->first();
        $this->verrouillerSource($operation->source_id);
        if ($operation->marche_id) {
            Marche::whereKey($operation->marche_id)->lockForUpdate()->first();
        }
        if ($operation->tdr_id) {
            Tdr::whereKey($operation->tdr_id)->lockForUpdate()->first();
        }
    }

    /** Revérifie tous les plafonds d'un engagement (après l'annulation d'un dégagement). */
    public function exigerPlafonds(Engagement $engagement): void
    {
        $this->controler($engagement);
    }

    protected function controler(Model $operation): void
    {
        /** @var Engagement $operation */
        $exercice = $operation->exercice()->first();
        RegleMetier::si($operation->date_engagement->lt($exercice->date_debut) || $operation->date_engagement->gt($exercice->date_fin),
            'La date d\'engagement doit être comprise dans l\'exercice '.$exercice->annee.'.');
        RegleMetier::si($operation->date_engagement->isFuture(), 'La date d\'engagement ne peut pas être future.');
        $ligne = $operation->ligne()->first();
        RegleMetier::si(! $ligne->ptba_id && ! $ligne->creditsHors()->exists(), 'La ligne hors PTBA n\'a pas de crédits.');

        // Les dégagements enregistrés réduisent ce que l'engagement consomme.
        $net = Argent::moins($operation->montant, $this->credits->degage($operation->id));

        // Plafond à tous les niveaux : ligne × source, opération, activité, composante, PTBA.
        app(ControleCredits::class)->exigerDisponible($ligne, $operation->source_id, $net, $operation->id);

        if ($operation->marche_id) {
            $marche = Marche::findOrFail($operation->marche_id);
            RegleMetier::si(! in_array($marche->statut, ['attribue', 'execution'], true), 'Le marché '.$marche->reference.' n\'est pas attribué ou en exécution.');
            RegleMetier::si($marche->fournisseur_id !== $operation->fournisseur_id, 'Le fournisseur doit être le titulaire du marché '.$marche->reference.'.');
            RegleMetier::si($marche->activite_element_id !== null && $marche->activite_element_id !== $operation->activite_element_id,
                'Le marché '.$marche->reference.' relève d\'une autre activité que la ligne budgétaire choisie.');
            $reste = Argent::moins($marche->plafond(), $this->credits->engageActifMarche($marche->id, $operation->id));
            RegleMetier::si(Argent::superieur($net, $reste),
                'Plafond du marché dépassé : il reste '.Argent::format($reste).' à engager sur '.$marche->reference.' (avenants compris).');
        }

        if ($operation->tdr_id) {
            $tdr = Tdr::findOrFail($operation->tdr_id);
            RegleMetier::si(! $tdr->estActif(), 'Le TDR '.$tdr->reference.' est annulé.');
            RegleMetier::si($tdr->ptba_id !== $operation->ptba_id || $tdr->activite_element_id !== $operation->activite_element_id,
                'Le TDR '.$tdr->reference.' relève d\'une autre activité que la ligne budgétaire choisie.');
            $reste = Argent::moins($tdr->montant, $this->credits->engageActifTdr($tdr->id, $operation->id));
            RegleMetier::si(Argent::superieur($net, $reste),
                'Montant du TDR dépassé : il reste '.Argent::format($reste).' à engager sur '.$tdr->reference.'.');
        }
    }

    protected function exigerOuvertPour(Model $operation): void
    {
        $this->exigerOuvert(Exercice::findOrFail($operation->exercice_id), $operation->ptba_id ? Ptba::find($operation->ptba_id) : null);
    }

    protected function verifierAval(Model $operation): void
    {
        $mandate = $this->credits->mandate($operation->id);
        $degage = $this->credits->degage($operation->id);
        RegleMetier::si(Argent::superieur(Argent::plus($mandate, $degage), $operation->montant),
            'L\'engagement ne peut pas descendre sous le montant déjà mandaté et dégagé ('.Argent::format(Argent::plus($mandate, $degage)).').');
        if (Argent::positif($mandate) || Argent::positif($degage)) {
            RegleMetier::si($operation->wasChanged(['ligne_budgetaire_id', 'source_id']), 'La ligne et la source ne changent plus : des mandats ou des dégagements s\'appuient sur cet engagement.');
        }
        $mandats = Mandatement::where('engagement_id', $operation->id)->whereIn('statut', StatutOperation::ACTIFS);
        RegleMetier::si($operation->wasChanged('marche_id') && (clone $mandats)->whereNotNull('facture_id')->exists(), 'Le marché ne change plus : des mandats portent ses factures.');
        $premier = (clone $mandats)->min('date_mandat');
        RegleMetier::si($premier !== null && $operation->date_engagement->toDateString() > substr($premier, 0, 10), 'La date d\'engagement ne peut pas suivre celle d\'un mandat enregistré.');
    }

    protected function verifierAnnulation(Model $operation): void
    {
        RegleMetier::si(Argent::positif($this->credits->mandate($operation->id)), 'Annulation impossible : un mandat s\'appuie sur cet engagement. Annulez-le d\'abord.');
    }

    /** Montants de suivi d'un engagement. */
    public function situation(Engagement $e): array
    {
        $degage = $this->credits->degage($e->id);
        $net = Argent::moins($e->montant, $degage);
        $mandate = $this->credits->mandate($e->id);

        return [
            'montant' => $e->montant,
            'degage' => $degage,
            'net' => $net,
            'mandate' => $mandate,
            'reste_a_mandater' => $e->statut === StatutOperation::Valide ? Argent::moins($net, $mandate) : '0.00',
        ];
    }
}
