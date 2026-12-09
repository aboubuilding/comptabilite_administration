<?php

namespace App\Services;

use App\Support\Argent;
use Illuminate\Support\Collection;

/** Totaux et taux. Les taux sont toujours calculés sur les montants cumulés (règle non négociable n° 7). */
class IndicateursService
{
    public function totaux(Collection $lignes): array
    {
        $t = [];
        foreach (['credit', 'engage', 'mandate', 'paye', 'attente'] as $c) {
            $t[$c] = Argent::somme($lignes->pluck($c)->map(fn ($v) => $v ?? '0'));
        }
        // Seul le décaissement consomme les crédits (décision du lot 6).
        $t['disponible'] = Argent::moins($t['credit'], $t['paye']);
        $t['reste_a_mandater'] = Argent::moins($t['engage'], $t['mandate']);
        $t['reste_a_payer'] = Argent::moins($t['mandate'], $t['paye']);

        return $t + [
            'taux_engagement' => Argent::taux($t['engage'], $t['credit']),
            'taux_mandatement' => Argent::taux($t['mandate'], $t['credit']),
            'taux_decaissement' => Argent::taux($t['paye'], $t['credit']),
            'mandate_sur_engage' => Argent::taux($t['mandate'], $t['engage']),
            'decaisse_sur_mandate' => Argent::taux($t['paye'], $t['mandate']),
        ];
    }

    /** Regroupe selon une clé : la somme des groupes est égale au total par construction. */
    public function grouper(Collection $lignes, string|callable $cle): Collection
    {
        return $lignes->groupBy($cle)->map(fn (Collection $g, $k) => $this->totaux($g) + ['cle' => $k]);
    }
}
