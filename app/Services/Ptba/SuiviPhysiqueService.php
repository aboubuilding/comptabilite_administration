<?php

namespace App\Services\Ptba;

use App\Enums\StatutPtba;
use App\Enums\TypeElement;
use App\Models\ElementVersion;
use App\Models\Indicateur;
use App\Models\IndicateurCible;
use App\Models\LigneCout;
use App\Models\Programmation;
use App\Models\Ptba;
use App\Models\PtbaVersion;
use App\Models\Realisation;
use App\Models\User;
use App\Support\Argent;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\RegleMetier;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/** Suivi physique : réalisations et taux d'exécution (pondérés par le coût des activités, D5). */
class SuiviPhysiqueService
{
    public function realiser(Indicateur $indicateur, array $d, User $user): Realisation
    {
        $ptba = Ptba::findOrFail($indicateur->ptba_id);
        Droits::exiger($user, 'suivi.saisir', $ptba->direction_id);
        RegleMetier::si($ptba->statut !== StatutPtba::EnCours, 'Le suivi physique se saisit sur un PTBA en cours.');
        $q = Argent::normaliser($d['quantite']);
        RegleMetier::si($q === null || ! Argent::positif($q), 'La quantité réalisée doit être positive.');
        RegleMetier::si($d['date_effective'] > today()->toDateString(), 'La date effective ne peut pas être future.');
        RegleMetier::si($d['date_effective'] < $ptba->date_debut->toDateString(), 'La date effective précède le début du PTBA.');

        return Realisation::create(['indicateur_id' => $indicateur->id, 'quantite' => $q, 'date_effective' => $d['date_effective'], 'commentaire' => $d['commentaire'] ?? null, 'saisi_par' => $user->id]);
    }

    public function annuler(Realisation $r, string $motif, User $user): void
    {
        Droits::exiger($user, 'suivi.saisir', Ptba::findOrFail($r->indicateur->ptba_id)->direction_id);
        RegleMetier::si($r->annule_le !== null, 'Réalisation déjà annulée.');
        $r->update(['annule_le' => now(), 'motif_annulation' => $motif]);
        Journal::tracer('annulation', $r, null, null, $motif);
    }

    public function changerStatutActivite(ElementVersion $activite, string $statut, User $user): void
    {
        Droits::exiger($user, 'suivi.saisir', $activite->version->ptba->direction_id);
        RegleMetier::si(! array_key_exists($statut, ElementVersion::STATUTS_EXECUTION), 'Statut inconnu.');
        $activite->update(['statut_execution' => $statut]);
    }

    /**
     * Activités d'une version avec leurs indicateurs, coûts et taux.
     *
     * @return Collection<int, array>
     */
    public function activites(PtbaVersion $version): Collection
    {
        $noeuds = ElementVersion::with(['element', 'responsable'])->where('ptba_version_id', $version->id)->get();
        $parId = $noeuds->keyBy('ptba_element_id');
        $cibles = IndicateurCible::with('indicateur.realisations')->where('ptba_version_id', $version->id)->get()->groupBy(fn ($c) => $c->indicateur->ptba_element_id);
        $programmes = Programmation::where('ptba_version_id', $version->id)->get()->groupBy('indicateur_id');
        $activiteDe = function (?int $elementId) use ($parId): ?int {
            for ($n = $parId->get($elementId); $n; $n = $parId->get($n->parent_element_id)) {
                if ($n->element->type === TypeElement::Activite->value) {
                    return $n->ptba_element_id;
                }
            }

            return null;
        };
        $couts = [];
        foreach (LigneCout::with('ligne')->where('ptba_version_id', $version->id)->get() as $c) {
            if ($a = $activiteDe($c->ligne->ptba_element_id)) {
                $couts[$a] = Argent::plus($couts[$a] ?? '0', $c->cout_prevu);
            }
        }

        return $noeuds->filter(fn ($n) => $n->element->type === TypeElement::Activite->value)->sortBy('code')->map(function ($a) use ($cibles, $programmes, $couts) {
            $indicateurs = ($cibles->get($a->ptba_element_id) ?? collect())->map(function ($c) use ($programmes) {
                $realisations = $c->indicateur->realisations->whereNull('annule_le');
                $realise = Argent::somme($realisations->pluck('quantite'));
                $mois = ($programmes->get($c->indicateur_id) ?? collect())->mapWithKeys(fn ($p) => [$p->mois => $p->quantite])->all();
                $aDate = Argent::somme(collect($mois)->filter(fn ($q, $m) => $m <= now()->month)->values());

                return [
                    'indicateur' => $c->indicateur, 'cible' => $c->cible, 'reference' => $c->valeur_reference, 'realise' => $realise,
                    'prevu' => Argent::somme(array_values($mois)), 'prevu_a_date' => $aDate, 'mois' => $mois,
                    'mois_realise' => $realisations->groupBy(fn ($r) => $r->date_effective->month)->map(fn ($g) => Argent::somme($g->pluck('quantite')))->all(),
                    'derniere_date' => $realisations->max('date_effective'),
                    'taux' => Argent::min(Argent::taux($realise, $c->cible) ?? '0', '100'),
                ];
            })->values();
            $taux = $this->moyennePonderee($indicateurs->map(fn ($i) => [$i['taux'], $i['indicateur']->poids]));

            return [
                'noeud' => $a, 'cout' => $couts[$a->ptba_element_id] ?? '0.00', 'indicateurs' => $indicateurs, 'taux' => $taux,
                'en_retard' => $a->date_fin !== null && $a->date_fin->lt(today()) && ($taux === null || Argent::cmp($taux, '100') < 0) && $a->statut_execution !== 'terminee',
            ];
        })->values();
    }

    /** Moyenne pondérée par le coût ; poids égaux si tous les coûts sont nuls. Activités sans cible exclues. */
    public function tauxGlobal(Collection $activites): ?string
    {
        $mesurables = $activites->filter(fn ($a) => $a['taux'] !== null);
        $sansCout = $mesurables->every(fn ($a) => ! Argent::positif($a['cout']));

        return $this->moyennePonderee($mesurables->map(fn ($a) => [$a['taux'], $sansCout ? '1' : $a['cout']]));
    }

    private function moyennePonderee(Collection $couples): ?string
    {
        $total = BigDecimal::zero();
        $poids = BigDecimal::zero();
        foreach ($couples as [$valeur, $p]) {
            $total = $total->plus(Argent::d($valeur)->multipliedBy(Argent::d($p)));
            $poids = $poids->plus(Argent::d($p));
        }

        return $poids->isZero() ? null : $total->dividedBy($poids, 2, RoundingMode::HalfUp)->toString();
    }
}
