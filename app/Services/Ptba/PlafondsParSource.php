<?php

namespace App\Services\Ptba;

use App\Models\ComposanteFinancement;
use App\Models\Credit;
use App\Models\ElementVersion;
use App\Models\LigneBudgetaire;
use App\Models\LigneCout;
use App\Models\ProgrammationFinanciere;
use App\Models\PtbaFinancement;
use App\Models\PtbaVersion;
use App\Models\SourceFinancement;
use App\Support\Argent;
use App\Support\RegleMetier;
use Illuminate\Support\Collection;

/**
 * Financement par source à chaque niveau (décision Q7, option « blocage ») :
 * - une activité porte son budget et ses crédits par source ;
 * - une composante peut répartir son budget par source : cette répartition égale son budget et plafonne, source par
 *   source, ses activités et sous-composantes ; sans répartition, elle compte pour le cumul de ses enfants ;
 * - les contributions annoncées au niveau du PTBA plafonnent, source par source, ses composantes ; le budget total du
 *   PTBA plafonne le coût de ses activités ;
 * - la programmation financière mensuelle d'une activité ne dépasse pas son budget.
 */
class PlafondsParSource
{
    /**
     * Par élément et par source : cumul (crédits de l'activité, ou de ses enfants pour une composante), compte (ce que
     * l'élément pèse chez son parent : sa répartition si elle existe, sinon son cumul), parts (répartition saisie).
     *
     * @return array{cumul: array<int, array<int, string>>, compte: array<int, array<int, string>>, parts: array<int, array<int, string>>,
     *               couts: array<int, string>, noeuds: Collection}
     */
    public function situation(PtbaVersion $version): array
    {
        $noeuds = ElementVersion::with('element')->where('ptba_version_id', $version->id)->get();
        $activiteDeLigne = LigneBudgetaire::where('ptba_id', $version->ptba_id)->pluck('ptba_element_id', 'id');
        $credits = [];
        foreach (Credit::where('ptba_version_id', $version->id)->get(['ligne_budgetaire_id', 'source_id', 'montant']) as $c) {
            $e = $activiteDeLigne[$c->ligne_budgetaire_id] ?? null;
            if ($e !== null) {
                $credits[$e][$c->source_id] = Argent::plus($credits[$e][$c->source_id] ?? '0', (string) $c->montant);
            }
        }
        $couts = [];
        foreach (LigneCout::where('ptba_version_id', $version->id)->get(['ligne_budgetaire_id', 'cout_prevu']) as $c) {
            $e = $activiteDeLigne[$c->ligne_budgetaire_id] ?? null;
            if ($e !== null) {
                $couts[$e] = Argent::plus($couts[$e] ?? '0', (string) $c->cout_prevu);
            }
        }
        $parts = [];
        foreach (ComposanteFinancement::where('ptba_version_id', $version->id)->get() as $p) {
            $parts[$p->ptba_element_id][$p->source_id] = Argent::str((string) $p->montant);
        }

        $enfants = $noeuds->groupBy(fn ($n) => $n->parent_element_id ?? 0);
        $cumul = [];
        $compte = [];
        $parcourir = function (ElementVersion $n) use (&$parcourir, &$cumul, &$compte, $enfants, $credits, $parts): array {
            $id = $n->ptba_element_id;
            $somme = $credits[$id] ?? [];
            foreach ($enfants->get($id, []) as $enfant) {
                foreach ($parcourir($enfant) as $source => $m) {
                    $somme[$source] = Argent::plus($somme[$source] ?? '0', $m);
                }
            }
            $cumul[$id] = $somme;

            return $compte[$id] = isset($parts[$id]) ? $parts[$id] : $somme;
        };
        foreach ($enfants->get(0, []) as $racine) {
            $parcourir($racine);
        }

        return compact('cumul', 'compte', 'parts', 'couts', 'noeuds');
    }

    /** Cumul par source des activités et sous-composantes d'une composante (base de la répartition calculée). */
    public function cumul(PtbaVersion $version, int $elementId): array
    {
        return array_filter($this->situation($version)['cumul'][$elementId] ?? [], fn ($m) => Argent::positif($m));
    }

    /** Après toute écriture sur le budget d'une version : chaque plafond tient. */
    public function exiger(PtbaVersion $version): void
    {
        $s = $this->situation($version);
        $codes = SourceFinancement::pluck('code', 'id');
        $source = fn (int $id) => $codes[$id] ?? (string) $id;
        $noeuds = $s['noeuds']->keyBy('ptba_element_id');

        foreach ($s['parts'] as $id => $parts) {
            $n = $noeuds->get($id);
            if (! $n) {
                continue;
            }
            $total = Argent::somme($parts);
            RegleMetier::si($n->budget === null || ! Argent::egal($total, $n->budget),
                'Composante '.$n->code.' : sa répartition par source ('.Argent::format($total).') doit égaler son budget ('.Argent::format($n->budget ?? '0').').');
            foreach (array_keys($s['cumul'][$id] + $parts) as $sourceId) {
                $reparti = $s['cumul'][$id][$sourceId] ?? '0';
                $part = $parts[$sourceId] ?? '0';
                RegleMetier::si(Argent::superieur($reparti, $part),
                    'Composante '.$n->code.', source '.$source($sourceId).' : ses activités et sous-composantes totaliseraient '.Argent::format($reparti)
                    .' pour une part de '.Argent::format($part).'.');
            }
        }

        $annonces = PtbaFinancement::where('ptba_version_id', $version->id)->pluck('montant', 'source_id');
        if ($annonces->isNotEmpty()) {
            $racines = [];
            foreach ($s['noeuds']->whereNull('parent_element_id') as $r) {
                foreach ($s['compte'][$r->ptba_element_id] ?? [] as $sourceId => $m) {
                    $racines[$sourceId] = Argent::plus($racines[$sourceId] ?? '0', $m);
                }
            }
            foreach ($racines as $sourceId => $reparti) {
                $annonce = Argent::str((string) ($annonces[$sourceId] ?? '0'));
                RegleMetier::si(Argent::superieur($reparti, $annonce),
                    'Source '.$source($sourceId).' : les composantes du PTBA totaliseraient '.Argent::format($reparti)
                    .' pour une contribution annoncée de '.Argent::format($annonce).'.');
            }
        }

        $couts = Argent::somme($s['couts']);
        RegleMetier::si(Argent::positif($version->budget_total) && Argent::superieur($couts, $version->budget_total),
            'Budget total du PTBA dépassé : ses activités totaliseraient '.Argent::format($couts).' pour un budget de '.Argent::format($version->budget_total).'.');

        $programme = [];
        foreach (ProgrammationFinanciere::where('ptba_version_id', $version->id)->get(['ptba_element_id', 'montant']) as $p) {
            $programme[$p->ptba_element_id] = Argent::plus($programme[$p->ptba_element_id] ?? '0', (string) $p->montant);
        }
        foreach ($programme as $id => $total) {
            $budget = $s['couts'][$id] ?? '0';
            RegleMetier::si(Argent::superieur($total, $budget),
                'Activité '.($noeuds->get($id)?->code ?? $id).' : la programmation financière ('.Argent::format($total).') dépasse son budget ('.Argent::format($budget).').');
        }
    }
}
