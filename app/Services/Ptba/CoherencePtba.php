<?php

namespace App\Services\Ptba;

use App\Enums\TypeElement;
use App\Models\Credit;
use App\Models\ElementVersion;
use App\Models\IndicateurCible;
use App\Models\LigneBudgetaire;
use App\Models\LigneCout;
use App\Models\PositionCredit;
use App\Models\Programmation;
use App\Models\PtbaFinancement;
use App\Models\PtbaVersion;
use App\Models\SourceFinancement;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;

/** Points à vérifier sur un PTBA : signalés à l'écran, ils ne bloquent pas la saisie (sauf les planchers). */
class CoherencePtba
{
    public function __construct(private readonly CreditRepositoryInterface $credits) {}

    /** @return list<string> */
    public function controler(PtbaVersion $version): array
    {
        $ptba = $version->ptba()->first();
        $erreurs = [];
        $noeuds = ElementVersion::with('element')->where('ptba_version_id', $version->id)->get();
        $couts = LigneCout::with('ligne')->where('ptba_version_id', $version->id)->get();
        $credits = Credit::where('ptba_version_id', $version->id)->get();
        $annonces = PtbaFinancement::where('ptba_version_id', $version->id)->get();
        $sources = SourceFinancement::pluck('code', 'id');

        $activites = $noeuds->filter(fn ($n) => $n->element->type === TypeElement::Activite->value);
        if ($activites->isEmpty()) {
            $erreurs[] = 'Le PTBA ne contient aucune activité.';
        }
        foreach ($noeuds->filter(fn ($n) => $n->element->type === TypeElement::Composante->value && $n->budget === null) as $c) {
            $erreurs[] = "Composante {$c->code} : budget non fixé.";
        }

        $parId = $noeuds->keyBy('ptba_element_id');
        foreach ($activites as $a) {
            if (! $a->responsable_id) {
                $erreurs[] = "Activité {$a->code} : aucun responsable.";
            }
            if (! $a->date_debut || ! $a->date_fin) {
                $erreurs[] = "Activité {$a->code} : période de réalisation incomplète.";
            } elseif ($a->date_debut->lt($ptba->date_debut) || $a->date_fin->gt($ptba->date_fin)) {
                $erreurs[] = "Activité {$a->code} : période hors de la période du PTBA.";
            }
            if (! $a->sans_cout) {
                $portees = $couts->filter(function ($c) use ($a, $parId) {
                    for ($n = $parId->get($c->ligne->ptba_element_id); $n; $n = $parId->get($n->parent_element_id)) {
                        if ($n->ptba_element_id === $a->ptba_element_id) {
                            return true;
                        }
                    }

                    return false;
                });
                if ($portees->isEmpty()) {
                    $erreurs[] = "Activité {$a->code} : non budgétée (ou cochez « sans coût »).";
                }
            }
        }

        $totalCouts = Argent::somme($couts->pluck('cout_prevu'));
        $totalCredits = Argent::somme($credits->pluck('montant'));
        $totalAnnonce = Argent::somme($annonces->pluck('montant'));
        $budget = $version->budget_total;

        if (! Argent::positif($budget)) {
            $erreurs[] = 'Le budget total doit être strictement positif.';
        }
        if (! Argent::egal($totalCouts, $budget)) {
            $erreurs[] = 'Le budget des activités ('.Argent::format($totalCouts).') diffère du budget total ('.Argent::format($budget).').';
        }
        if (Argent::superieur($totalAnnonce, $budget)) {
            $erreurs[] = 'Les contributions ('.Argent::format($totalAnnonce).') dépassent le budget total.';
        } elseif (! $ptba->financement_partiel_autorise && ! Argent::egal($totalAnnonce, $budget)) {
            $erreurs[] = 'La somme des financements ('.Argent::format($totalAnnonce).') doit égaler le budget total ('.Argent::format($budget).') : écart de '
                .Argent::format(Argent::moins($budget, $totalAnnonce)).'.';
        }
        foreach ($annonces->pluck('source_id')->merge($credits->pluck('source_id'))->unique() as $sourceId) {
            $annonce = Argent::somme($annonces->where('source_id', $sourceId)->pluck('montant'));
            $reparti = Argent::somme($credits->where('source_id', $sourceId)->pluck('montant'));
            if (! Argent::egal($annonce, $reparti)) {
                $erreurs[] = 'Source '.($sources[$sourceId] ?? $sourceId).' : contribution annoncée '.Argent::format($annonce).' mais '
                    .Argent::format($reparti).' répartis sur les activités.';
            }
        }
        if (! $ptba->financement_partiel_autorise && ! Argent::egal($totalCredits, $totalCouts)) {
            $erreurs[] = 'Certaines activités ne sont pas entièrement financées (financement partiel non autorisé).';
        }

        foreach (IndicateurCible::with('indicateur')->where('ptba_version_id', $version->id)->get() as $cible) {
            $programme = Argent::somme(Programmation::where('ptba_version_id', $version->id)->where('indicateur_id', $cible->indicateur_id)->pluck('quantite'));
            if (Argent::superieur($programme, $cible->cible)) {
                $erreurs[] = 'Résultat attendu « '.$cible->indicateur->libelle.' » : la programmation dépasse la cible.';
            }
        }

        return $erreurs;
    }

    /**
     * Les crédits ne descendent jamais sous le montant déjà décaissé :
     * ligne × source, ce qui garantit tous les niveaux supérieurs.
     *
     * @return list<string>
     */
    public function planchers(PtbaVersion $version): array
    {
        $credits = Credit::where('ptba_version_id', $version->id)->get();
        $sources = SourceFinancement::pluck('code', 'id');
        $lignes = LigneBudgetaire::where('ptba_id', $version->ptba_id)->get()->keyBy('id');
        $erreurs = [];
        foreach (PositionCredit::whereIn('ligne_budgetaire_id', $lignes->keys())->get() as $position) {
            $engage = $this->credits->consomme([$position->id]);
            if (! Argent::positif($engage)) {
                continue;
            }
            $nouveau = Argent::somme($credits->where('ligne_budgetaire_id', $position->ligne_budgetaire_id)->where('source_id', $position->source_id)->pluck('montant'));
            if (Argent::superieur($engage, $nouveau)) {
                $erreurs[] = 'Ligne '.$lignes[$position->ligne_budgetaire_id]->code.', source '.($sources[$position->source_id] ?? '').' : les crédits ('
                    .Argent::format($nouveau).') passeraient sous le montant déjà décaissé ('.Argent::format($engage).').';
            }
        }

        return $erreurs;
    }
}
