<?php

namespace App\Services\Reporting;

use App\Models as M;
use App\Services\Ptba\ArbreBudgetaire;
use App\Services\Ptba\PlafondsParSource;
use App\Services\Ptba\SuiviPhysiqueService;
use App\Support\Argent;
use App\Support\Mois;
use App\Support\RegleMetier;
use Illuminate\Support\Collection;

class EtatsService
{
    /** clé => [libellé, permission, exige un PTBA] */
    public const CATALOGUE = [
        'ptba-complet' => ['PTBA complet', 'ptba.consulter', true],
        'ptba-direction' => ['PTBA par direction', 'ptba.consulter', false],
        'ptba-exercice' => ['PTBA par exercice', 'ptba.consulter', false],
        'ptba-composante' => ['PTBA par composante', 'ptba.consulter', false],
        'budget-initial' => ['Budget initial et budget actualisé', 'ptba.consulter', true],
        'programmation-financiere' => ['Programmation financière mensuelle', 'ptba.consulter', true],
        'financements' => ['Financements par source', 'financements.consulter', false],
        'engagements' => ['État des engagements', 'engagements.consulter', false],
        'mandatements' => ['État des mandatements', 'mandatements.consulter', false],
        'decaissements' => ['État des décaissements', 'decaissements.consulter', false],
        'hors-ptba' => ['Dépenses hors PTBA', 'engagements.consulter', false],
        'non-soldes' => ['Engagements non soldés', 'engagements.consulter', false],
        'suivi-physique' => ['Rapport de suivi physique', 'ptba.consulter', true],
        'suivi-financier' => ['Rapport de suivi financier', 'reporting.consulter', false],
    ];

    public function __construct(private readonly SituationService $situation, private readonly SuiviPhysiqueService $suivi) {}

    public function construire(string $cle, array $filtres): Etat
    {
        $titre = self::CATALOGUE[$cle][0];
        $sousTitre = $this->contexte($filtres);

        return match ($cle) {
            'ptba-complet' => $this->ptbaComplet($titre, $filtres),
            'budget-initial' => $this->budgetInitial($titre, $filtres),
            'programmation-financiere' => $this->programmationFinanciere($titre, $filtres),
            'ptba-direction' => $this->groupes($titre, $sousTitre, ['rattachement' => 'ptba'] + $filtres, 'direction'),
            'ptba-exercice' => $this->groupes($titre, $sousTitre, ['rattachement' => 'ptba'] + $filtres, 'exercice'),
            'ptba-composante' => $this->groupes($titre, $sousTitre, ['rattachement' => 'ptba'] + $filtres, 'composante'),
            'financements' => $this->financements($titre, $sousTitre, $filtres),
            'engagements' => $this->engagements($titre, $sousTitre, $filtres),
            'mandatements' => $this->mandatements($titre, $sousTitre, $filtres),
            'decaissements' => $this->decaissements($titre, $sousTitre, $filtres),
            'hors-ptba' => $this->engagements($titre, $sousTitre, ['rattachement' => 'hors_ptba'] + $filtres),
            'non-soldes' => $this->nonSoldes($titre, $sousTitre, $filtres),
            'suivi-physique' => $this->suiviPhysique($titre, $filtres),
            'suivi-financier' => $this->groupes($titre, $sousTitre, $filtres, 'ligne'),
        };
    }

    private function contexte(array $f): string
    {
        $p = [];
        $p[] = $f['exercice_id'] ?? null ? 'Exercice '.M\Exercice::find($f['exercice_id'])?->annee : 'Tous les exercices';
        foreach (['direction_id' => [M\Direction::class, 'libelle'], 'ptba_id' => [M\Ptba::class, 'code'], 'source_id' => [M\SourceFinancement::class, 'code'], 'bailleur_id' => [M\Bailleur::class, 'sigle']] as $c => [$classe, $champ]) {
            if (! empty($f[$c])) {
                $p[] = $classe::find($f[$c])?->$champ;
            }
        }
        if (! empty($f['rattachement'])) {
            $p[] = $f['rattachement'] === 'ptba' ? 'Rattachées à un PTBA' : 'Hors PTBA';
        }
        if (! empty($f['pip'])) {
            $p[] = $f['pip'] === 'oui' ? 'Inscrites au PIP' : 'Hors PIP';
        }
        if (! empty($f['date_du']) || ! empty($f['date_au'])) {
            $p[] = 'Opérations du '.($f['date_du'] ?? '…').' au '.($f['date_au'] ?? '…');
        }

        return implode(' · ', array_filter($p));
    }

    private function groupes(string $titre, string $sousTitre, array $f, string $dimension): Etat
    {
        $lignes = $this->situation->lignes($f);
        $t = $this->situation->totaux($lignes);
        $colonnes = fn (array $x) => [$x['credit'], $x['engage'], $x['mandate'], $x['paye'], $x['disponible'], $x['taux_engagement'], $x['taux_decaissement']];

        return new Etat($titre, $sousTitre, [
            [SituationService::DIMENSIONS[$dimension], 'texte'], ['Crédits', 'montant'], ['Engagé', 'montant'], ['Mandaté', 'montant'],
            ['Décaissé', 'montant'], ['Disponible', 'montant'], ['Taux d\'engagement', 'taux'], ['Taux de décaissement', 'taux'],
        ], $this->situation->parDimension($lignes, $dimension)->map(fn ($g) => array_merge([$g['libelle']], $colonnes($g['totaux'])))->all(),
            array_merge(['TOTAL'], $colonnes($t)));
    }

    private function financements(string $titre, string $sousTitre, array $f): Etat
    {
        $lignes = $this->situation->lignes($f);
        $t = $this->situation->totaux($lignes);
        $colonnes = fn (array $x) => [$x['credit'], Argent::taux($x['credit'], $t['credit']), $x['engage'], $x['mandate'], $x['paye'], $x['disponible']];

        return new Etat($titre, $sousTitre, [
            ['Source', 'texte'], ['Contribution', 'montant'], ['Part', 'taux'], ['Engagé', 'montant'], ['Mandaté', 'montant'], ['Décaissé', 'montant'], ['Solde disponible', 'montant'],
        ], $this->situation->parDimension($lignes, 'source')->map(fn ($g) => array_merge([$g['libelle']], $colonnes($g['totaux'])))->all(),
            array_merge(['TOTAL'], $colonnes($t)));
    }

    /**
     * PTBA complet : à chaque niveau, budget, financement par source (répartition de la composante, ou cumul de ses
     * activités s'il n'y en a pas ; crédits de l'activité), reste à financer et responsable.
     */
    private function ptbaComplet(string $titre, array $f): Etat
    {
        $ptba = M\Ptba::findOrFail($f['ptba_id'] ?? 0);
        $version = $ptba->versionCourante();
        $s = app(PlafondsParSource::class)->situation($version);
        $noeuds = $version->elements()->with(['element', 'responsable'])->get();
        $sources = M\SourceFinancement::whereIn('id', collect($s['compte'])->flatMap(fn ($x) => array_keys($x))->unique()->all())->orderBy('code')->get();
        $budget = fn ($n) => $n->element->type === 'activite' ? ($s['couts'][$n->ptba_element_id] ?? '0.00') : (string) ($n->budget ?? Argent::somme($s['compte'][$n->ptba_element_id] ?? []));
        $niveaux = ['composante' => 'Composante', 'activite' => 'Activité'];
        $lignes = [];
        $parcourir = function (?int $parent, int $niveau) use (&$parcourir, $noeuds, $niveaux, $sources, $s, $budget, &$lignes) {
            foreach ($noeuds->where('parent_element_id', $parent)->sortBy(['ordre', 'code']) as $n) {
                $parSource = $s['compte'][$n->ptba_element_id] ?? [];
                $b = $budget($n);
                $lignes[] = array_merge([str_repeat('   ', $niveau).($niveaux[$n->element->type] ?? $n->element->type), $n->code, $n->libelle, $b],
                    $sources->map(fn ($x) => $parSource[$x->id] ?? null)->all(),
                    [Argent::max('0', Argent::moins($b, Argent::somme($parSource))), $n->responsable?->name ?? '']);
                $parcourir($n->ptba_element_id, $niveau + 1);
            }
        };
        $parcourir(null, 0);
        $racines = $noeuds->whereNull('parent_element_id');
        $totalBudget = Argent::somme($racines->map($budget));
        $totalSources = $sources->map(fn ($x) => Argent::somme($racines->map(fn ($n) => $s['compte'][$n->ptba_element_id][$x->id] ?? '0')))->all();

        return new Etat($titre, $ptba->code.' — '.$ptba->intitule.' · Exercice '.$ptba->exercice->annee.' · '.M\PtbaVersion::STATUTS[$version->statut].' · budget total '.Argent::format($version->budget_total),
            array_merge([['Niveau', 'texte'], ['Code', 'texte'], ['Intitulé', 'texte'], ['Budget', 'montant']], $sources->map(fn ($x) => [$x->code, 'montant'])->all(),
                [['Reste à financer', 'montant'], ['Responsable', 'texte']]),
            $lignes, array_merge(['TOTAL', '', '', $totalBudget], $totalSources, [Argent::max('0', Argent::moins($totalBudget, Argent::somme($totalSources))), '']));
    }

    /** Programmation financière mensuelle de chaque activité, avec le reste à programmer sur son budget. */
    private function programmationFinanciere(string $titre, array $f): Etat
    {
        $ptba = M\Ptba::findOrFail($f['ptba_id'] ?? 0);
        $version = $ptba->versionCourante();
        $s = app(PlafondsParSource::class)->situation($version);
        $programmes = M\ProgrammationFinanciere::where('ptba_version_id', $version->id)->get()->groupBy('ptba_element_id');
        $lignes = [];
        $totaux = array_fill(1, 12, '0.00');
        foreach ($s['noeuds']->filter(fn ($n) => $n->element->type === 'activite')->sortBy('code') as $n) {
            $mois = ($programmes[$n->ptba_element_id] ?? collect())->mapWithKeys(fn ($p) => [$p->mois => (string) $p->montant])->all();
            foreach ($mois as $m => $x) {
                $totaux[$m] = Argent::plus($totaux[$m], $x);
            }
            $cout = $s['couts'][$n->ptba_element_id] ?? '0.00';
            $lignes[] = array_merge([$n->code, $n->libelle, $cout], array_map(fn ($m) => $mois[$m] ?? null, range(1, 12)), [Argent::somme($mois), Argent::moins($cout, Argent::somme($mois))]);
        }
        $budget = Argent::somme(array_column($lignes, 2));

        return new Etat($titre, $ptba->code.' — '.$ptba->intitule.' · Exercice '.$ptba->exercice->annee,
            array_merge([['Code', 'texte'], ['Activité', 'texte'], ['Budget', 'montant']], array_map(fn ($m) => [$m, 'montant'], array_values(Mois::COURTS)),
                [['Programmé', 'montant'], ['Reste à programmer', 'montant']]),
            $lignes, array_merge(['TOTAL', '', $budget], array_values($totaux), [Argent::somme($totaux), Argent::moins($budget, Argent::somme($totaux))]));
    }

    /** Écarts entre le budget initial figé et le budget actualisé, par composante et activité. */
    private function budgetInitial(string $titre, array $f): Etat
    {
        $ptba = M\Ptba::findOrFail($f['ptba_id'] ?? 0);
        $initial = $ptba->budgetInitial();
        RegleMetier::si(! $initial, 'Le budget initial de ce PTBA n\'a pas été figé.');
        $arbre = app(ArbreBudgetaire::class)->construire($ptba, $ptba->versionCourante(), $this->situation->lignes(['ptba_id' => $ptba->id]));
        $lignes = [];
        $parcourir = function (array $branches, int $niveau) use (&$parcourir, &$lignes) {
            foreach ($branches as $b) {
                $x = $b['figures'];
                $lignes[] = [str_repeat('   ', $niveau).$b['libelle_niveau'], $b['noeud']->code, $b['noeud']->libelle, $x['initial'], $x['cout'], Argent::moins($x['cout'], $x['initial']), $x['paye'], Argent::taux($x['paye'], $x['cout'])];
                $parcourir($b['enfants'], $niveau + 1);
            }
        };
        $parcourir($arbre['racines'], 0);
        $t = $arbre['total'];

        return new Etat($titre, $ptba->code.' — '.$ptba->intitule.' · budget initial figé le '.$initial->valide_le?->format('d/m/Y'),
            [['Niveau', 'texte'], ['Code', 'texte'], ['Intitulé', 'texte'], ['Budget initial', 'montant'], ['Budget actualisé', 'montant'], ['Écart', 'montant'], ['Décaissé', 'montant'], ['Taux de décaissement', 'taux']],
            $lignes, ['TOTAL', '', '', $t['initial'], $t['cout'], Argent::moins($t['cout'], $t['initial']), $t['paye'], Argent::taux($t['paye'], $t['cout'])]);
    }

    /** Engagements visibles selon les filtres de situation (mêmes critères que les indicateurs). */
    private function requeteEngagements(array $f)
    {
        return M\Engagement::query()
            ->when($f['exercice_id'] ?? null, fn ($q, $v) => $q->where('exercice_id', $v))
            ->when($f['direction_id'] ?? null, fn ($q, $v) => $q->where('direction_id', $v))
            ->when(isset($f['directions']), fn ($q) => $q->whereIn('direction_id', $f['directions'] ?: [0]))
            ->when($f['ptba_id'] ?? null, fn ($q, $v) => $q->where('ptba_id', $v))
            ->when($f['source_id'] ?? null, fn ($q, $v) => $q->where('source_id', $v))
            ->when($f['bailleur_id'] ?? null, fn ($q, $v) => $q->whereIn('source_id', M\SourceFinancement::where('bailleur_id', $v)->pluck('id')))
            ->when($f['rattachement'] ?? null, fn ($q, $v) => $q->where('rattachement', $v))
            ->when($f['pip'] ?? null, fn ($q, $v) => $q->where('inscrit_pip', $v === 'oui'));
    }

    private function periode($q, array $f, string $colonne)
    {
        return $q->when($f['date_du'] ?? null, fn ($q, $d) => $q->whereDate($colonne, '>=', $d))
            ->when($f['date_au'] ?? null, fn ($q, $d) => $q->whereDate($colonne, '<=', $d));
    }

    /** Les saisies annulées restent listées, avec leur statut, mais ne comptent pas. */
    private function totalDe(Collection $c, array $statuts): string
    {
        return Argent::somme($c->filter(fn ($o) => in_array($o->statut->value, $statuts, true))->pluck('montant'));
    }

    private function engagements(string $titre, string $sousTitre, array $f): Etat
    {
        $liste = $this->periode($this->requeteEngagements($f), $f, 'date_engagement')
            ->with(['source', 'ligne', 'ptba', 'categorie'])->orderBy('date_engagement')->orderBy('id')->get();
        $degages = M\Degagement::whereIn('engagement_id', $liste->pluck('id'))->where('statut', 'valide')->get()->groupBy('engagement_id');
        $net = fn ($e) => Argent::moins($e->montant, Argent::somme(($degages[$e->id] ?? collect())->pluck('montant')));

        return new Etat($titre, $sousTitre, [
            ['Référence', 'texte'], ['Date', 'texte'], ['PTBA / catégorie', 'texte'], ['Ligne', 'texte'], ['Source', 'texte'], ['Bénéficiaire', 'texte'], ['Objet', 'texte'], ['PIP', 'texte'], ['Montant net', 'montant'], ['Statut', 'texte'],
        ], $liste->map(fn ($e) => [$e->reference, $e->date_engagement->format('d/m/Y'), $e->ptba?->code ?? $e->categorie?->libelle, $e->ligne->code, $e->source->code, $e->beneficiaire, $e->objet, $e->inscrit_pip ? 'Oui' : 'Non', $net($e), $e->statut->label()])->all(),
            ['TOTAL (hors annulés)', '', '', '', '', '', '', '', Argent::somme($liste->filter(fn ($e) => $e->statut->value === 'valide')->map($net)), '']);
    }

    private function mandatements(string $titre, string $sousTitre, array $f): Etat
    {
        $liste = $this->periode(M\Mandatement::whereIn('engagement_id', $this->requeteEngagements($f)->select('id')), $f, 'date_mandat')
            ->with(['engagement.source'])->orderBy('date_mandat')->orderBy('id')->get();

        return new Etat($titre, $sousTitre, [['Référence', 'texte'], ['Date', 'texte'], ['Engagement', 'texte'], ['Source', 'texte'], ['Bénéficiaire', 'texte'], ['Service fait', 'texte'], ['Montant', 'montant'], ['Statut', 'texte']],
            $liste->map(fn ($m) => [$m->reference, $m->date_mandat->format('d/m/Y'), $m->engagement->reference, $m->engagement->source->code, $m->beneficiaire, $m->service_fait_le->format('d/m/Y'), $m->montant, $m->statut->label()])->all(),
            ['TOTAL (hors annulés)', '', '', '', '', '', $this->totalDe($liste, ['valide']), '']);
    }

    private function decaissements(string $titre, string $sousTitre, array $f): Etat
    {
        $mandats = M\Mandatement::whereIn('engagement_id', $this->requeteEngagements($f)->select('id'))->select('id');
        $liste = $this->periode(M\Decaissement::whereIn('mandatement_id', $mandats), $f, 'date_paiement')
            ->with(['mandatement.engagement.source', 'compte'])->orderBy('date_paiement')->orderBy('id')->get();

        return new Etat($titre, $sousTitre, [['Référence', 'texte'], ['Date', 'texte'], ['Mandat', 'texte'], ['Source', 'texte'], ['Bénéficiaire', 'texte'], ['Mode', 'texte'], ['Transaction', 'texte'], ['Montant', 'montant'], ['Statut', 'texte']],
            $liste->map(fn ($p) => [$p->reference, $p->date_paiement->format('d/m/Y'), $p->mandatement->reference, $p->mandatement->engagement->source->code, $p->beneficiaire, M\Decaissement::MODES[$p->mode_paiement], $p->reference_transaction, $p->montant, $p->statut->label()])->all(),
            ['TOTAL (hors annulés)', '', '', '', '', '', '', $this->totalDe($liste, ['confirme']), '']);
    }

    /** Engagements non intégralement payés : affichés, sans report ni annulation automatique. */
    private function nonSoldes(string $titre, string $sousTitre, array $f): Etat
    {
        $lignes = [];
        $totaux = ['0', '0', '0', '0'];
        $liste = $this->requeteEngagements($f)->where('statut', 'valide')->with(['source', 'ptba', 'exercice', 'degagements', 'mandatements.decaissements'])->orderBy('reference')->get();
        foreach ($liste as $e) {
            $net = Argent::moins($e->montant, Argent::somme($e->degagements->where('statut.value', 'valide')->pluck('montant')));
            $mandate = Argent::somme($e->mandatements->where('statut.value', 'valide')->pluck('montant'));
            $paye = Argent::somme($e->mandatements->flatMap->decaissements->where('statut.value', 'confirme')->pluck('montant'));
            $reste = Argent::moins($net, $paye);
            if (! Argent::positif($reste)) {
                continue;
            }
            $lignes[] = [$e->reference, $e->exercice->annee, $e->ptba?->code ?? 'Hors PTBA', $e->source->code, $e->beneficiaire, $net, $mandate, $paye, $reste];
            foreach ([$net, $mandate, $paye, $reste] as $i => $v) {
                $totaux[$i] = Argent::plus($totaux[$i], $v);
            }
        }

        return new Etat($titre, $sousTitre, [['Référence', 'texte'], ['Exercice', 'texte'], ['Rattachement', 'texte'], ['Source', 'texte'], ['Bénéficiaire', 'texte'], ['Engagé net', 'montant'], ['Mandaté', 'montant'], ['Payé', 'montant'], ['Non soldé', 'montant']],
            $lignes, array_merge(['TOTAL', '', '', '', ''], $totaux));
    }

    private function suiviPhysique(string $titre, array $f): Etat
    {
        $ptba = M\Ptba::findOrFail($f['ptba_id'] ?? 0);
        $version = $ptba->versionCourante();
        RegleMetier::si(! $version, 'Aucune version.');
        $activites = $this->suivi->activites($version);
        $lignes = [];
        foreach ($activites as $a) {
            foreach ($a['indicateurs'] as $i) {
                $lignes[] = [$a['noeud']->code.' — '.$a['noeud']->libelle, $i['indicateur']->libelle, $i['indicateur']->unite, $i['cible'], $i['prevu_a_date'], $i['realise'], $i['taux'],
                    $a['noeud']->date_fin?->format('d/m/Y'), $i['derniere_date']?->format('d/m/Y'), $a['en_retard'] ? 'En retard' : ''];
            }
        }

        return new Etat($titre, $ptba->code.' — '.$ptba->intitule.' · Taux physique global (pondéré par le coût) : '.Argent::formatTaux($this->suivi->tauxGlobal($activites)),
            [['Activité', 'texte'], ['Indicateur', 'texte'], ['Unité', 'texte'], ['Cible', 'nombre'], ['Prévu à date', 'nombre'], ['Réalisé', 'nombre'], ['Taux', 'taux'], ['Date prévue', 'texte'], ['Date effective', 'texte'], ['Alerte', 'texte']], $lignes);
    }
}
