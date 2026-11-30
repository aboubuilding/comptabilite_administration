<?php

namespace App\Services\Ptba;

use App\Models\ElementVersion;
use App\Models\LigneCout;
use App\Models\Marche;
use App\Models\PtbaVersion;
use App\Models\Tdr;
use App\Support\Argent;
use App\Support\RegleMetier;
use Illuminate\Support\Collection;

/**
 * Le budget d'une composante est une enveloppe, vérifiée sur deux plans :
 * 1. budget réparti : sous-composantes (pour leur enveloppe) + budgets de ses activités ;
 * 2. exécution engagée en TDR et marchés : TDR actifs + marchés non annulés de toutes ses activités.
 * Aucun des deux ne peut dépasser l'enveloppe.
 */
class EnveloppeComposante
{
    /**
     * @return array<int, array{noeud: ElementVersion, budget: ?string, reparti: string, execution: string}> par composante
     */
    public function situation(PtbaVersion $version): array
    {
        $noeuds = ElementVersion::with('element')->where('ptba_version_id', $version->id)->get();
        $enfants = $noeuds->groupBy(fn ($n) => $n->parent_element_id ?? 0);
        $couts = [];
        foreach (LigneCout::with('ligne')->where('ptba_version_id', $version->id)->get() as $c) {
            $element = $c->ligne->ptba_element_id;
            $couts[$element] = Argent::plus($couts[$element] ?? '0', $c->cout_prevu);
        }
        $execution = $this->executionParActivite($noeuds);

        $resultat = [];
        // Retourne [budget compté chez le parent, exécution de la branche].
        $parcourir = function (ElementVersion $n) use (&$parcourir, &$resultat, $enfants, $couts, $execution): array {
            if ($n->element->type === 'activite') {
                return [$couts[$n->ptba_element_id] ?? '0.00', $execution[$n->ptba_element_id] ?? '0.00'];
            }
            $reparti = $couts[$n->ptba_element_id] ?? '0.00';
            $engage = '0.00';
            foreach ($enfants->get($n->ptba_element_id, []) as $enfant) {
                [$budget, $branche] = $parcourir($enfant);
                $reparti = Argent::plus($reparti, $budget);
                $engage = Argent::plus($engage, $branche);
            }
            $resultat[$n->ptba_element_id] = ['noeud' => $n, 'budget' => $n->budget, 'reparti' => $reparti, 'execution' => $engage];

            // Une sous-composante compte pour son enveloppe chez sa parente.
            return [$n->budget ?? $reparti, $engage];
        };
        foreach ($enfants->get(0, []) as $racine) {
            $parcourir($racine);
        }

        return $resultat;
    }

    private function executionParActivite(Collection $noeuds): array
    {
        $activites = $noeuds->filter(fn ($n) => $n->element->type === 'activite')->pluck('ptba_element_id');
        $total = [];
        foreach (Tdr::where('statut', 'actif')->whereIn('activite_element_id', $activites)->get(['activite_element_id', 'montant']) as $t) {
            $total[$t->activite_element_id] = Argent::plus($total[$t->activite_element_id] ?? '0', $t->montant);
        }
        foreach (Marche::whereIn('activite_element_id', $activites)->whereNotIn('statut', ['annule', 'resilie'])->get() as $m) {
            $total[$m->activite_element_id] = Argent::plus($total[$m->activite_element_id] ?? '0', $m->plafond());
        }

        return $total;
    }

    /** Après une écriture sur le budget : toutes les enveloppes tiennent. */
    public function exiger(PtbaVersion $version): void
    {
        foreach ($this->situation($version) as $s) {
            $this->controler($s, true, true);
        }
    }

    /** Après l'ajout ou la modification d'un TDR ou d'un marché : les enveloppes au-dessus de l'activité tiennent. */
    public function exigerPourActivite(PtbaVersion $version, int $activiteElementId): void
    {
        $situation = $this->situation($version);
        $parents = ElementVersion::where('ptba_version_id', $version->id)->pluck('parent_element_id', 'ptba_element_id');
        for ($id = $parents[$activiteElementId] ?? null; $id; $id = $parents[$id] ?? null) {
            if (isset($situation[$id])) {
                $this->controler($situation[$id], false, true);
            }
        }
    }

    private function controler(array $s, bool $repartition, bool $execution): void
    {
        $code = $s['noeud']->code;
        $besoin = ($repartition && Argent::positif($s['reparti'])) || ($execution && Argent::positif($s['execution']));
        if ($s['budget'] === null) {
            RegleMetier::si($besoin, 'Fixez d\'abord le budget de la composante '.$code.' (menu « Actions » → « Gérer le budget »).');

            return;
        }
        RegleMetier::si($repartition && Argent::superieur($s['reparti'], $s['budget']),
            'Budget de la composante '.$code.' dépassé : ses activités et sous-composantes totaliseraient '.Argent::format($s['reparti'])
            .' pour une enveloppe de '.Argent::format($s['budget']).'.');
        RegleMetier::si($execution && Argent::superieur($s['execution'], $s['budget']),
            'Budget de la composante '.$code.' dépassé : ses TDR et marchés totaliseraient '.Argent::format($s['execution'])
            .' pour une enveloppe de '.Argent::format($s['budget']).'.');
    }
}
