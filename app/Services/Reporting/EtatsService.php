<?php

namespace App\Services\Reporting;

use App\Models as M;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\Ptba\ArbreBudgetaire;
use App\Services\Ptba\EcartsService;
use App\Services\Ptba\PlafondsParSource;
use App\Services\Ptba\SuiviPhysiqueService;
use App\Support\Argent;
use App\Support\Mois;
use App\Support\RegleMetier;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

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
        'mandatements' => ['État des ordonnancements', 'mandatements.consulter', false],
        'decaissements' => ['État des décaissements', 'decaissements.consulter', false],
        'hors-ptba' => ['Dépenses hors PTBA', 'engagements.consulter', false],
        'non-soldes' => ['Dépenses non soldées', 'engagements.consulter', false],
        'suivi-physique' => ['Rapport de suivi physique', 'ptba.consulter', true],
        'suivi-financier' => ['Rapport de suivi financier', 'reporting.consulter', false],
        'pip-rubriques' => ['Dépenses par rubrique PIP', 'engagements.consulter', false],
        'devises' => ['Dépenses en devises', 'engagements.consulter', false],
        'en-attente' => ['Saisies en attente de validation', 'engagements.consulter', false],
        'tiers' => ['Paiements par fournisseur et bénéficiaire', 'engagements.consulter', false],
        'ecarts-physique-financier' => ['Écarts physique et financier', 'ptba.consulter', true],
        'suivi-activite-source' => ['Suivi par activité et par source', 'reporting.consulter', false],
        'consolidation' => ['Consolidation PTBA, composante, activité', 'reporting.consulter', false],
        // Détail d'un montant de la situation (quatrième valeur : hors de la liste des états).
        'detail-situation' => ['Détail d\'un montant', 'reporting.consulter', false, true],
    ];

    /** Thèmes de la page « États et exports » : thème => états, dans l'ordre d'affichage. */
    public const THEMES = [
        'Planification' => ['ptba-complet', 'ptba-direction', 'ptba-exercice', 'ptba-composante', 'budget-initial', 'programmation-financiere'],
        'Financement' => ['financements'],
        'Exécution des dépenses' => ['engagements', 'mandatements', 'decaissements', 'non-soldes', 'en-attente', 'tiers', 'devises'],
        'Hors PTBA et PIP' => ['hors-ptba', 'pip-rubriques'],
        'Suivi et consolidation' => ['suivi-financier', 'suivi-activite-source', 'consolidation', 'suivi-physique', 'ecarts-physique-financier'],
    ];

    public function __construct(private readonly SituationService $situation, private readonly SuiviPhysiqueService $suivi, private readonly SuiviService $suiviFinancier) {}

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
            'engagements' => $this->saisies($titre, $sousTitre, $filtres, 'engagement'),
            'mandatements' => $this->saisies($titre, $sousTitre, $filtres, 'ordonnancement'),
            'decaissements' => $this->saisies($titre, $sousTitre, $filtres, 'decaissement'),
            'hors-ptba' => $this->depenses($titre, $sousTitre, ['rattachement' => 'hors_ptba'] + $filtres),
            'non-soldes' => $this->nonSoldes($titre, $sousTitre, $filtres),
            'suivi-physique' => $this->suiviPhysique($titre, $filtres),
            'suivi-financier' => $this->groupes($titre, $sousTitre, $filtres, 'ligne'),
            'pip-rubriques' => $this->pipRubriques($titre, $sousTitre, $filtres),
            'devises' => $this->devises($titre, $sousTitre, $filtres),
            'en-attente' => $this->enAttente($titre, $sousTitre, $filtres),
            'tiers' => $this->tiers($titre, $sousTitre, $filtres),
            'ecarts-physique-financier' => $this->ecarts($titre, $filtres),
            'suivi-activite-source' => $this->activiteSource($titre, $sousTitre, $filtres),
            'consolidation' => $this->consolidation($titre, $sousTitre, $filtres),
            'detail-situation' => $this->detail($titre, $sousTitre, $filtres),
        };
    }

    public function contexte(array $f): string
    {
        $p = [];
        $p[] = $f['exercice_id'] ?? null ? 'Exercice '.M\Exercice::find($f['exercice_id'])?->annee : 'Tous les exercices';
        foreach (['direction_id' => [M\Direction::class, 'libelle'], 'ptba_id' => [M\Ptba::class, 'code'], 'source_id' => [M\SourceFinancement::class, 'code'], 'bailleur_id' => [M\Bailleur::class, 'sigle']] as $c => [$classe, $champ]) {
            if (! empty($f[$c])) {
                $p[] = $classe::find($f[$c])?->$champ;
            }
        }
        if (! empty($f['ligne_id'])) {
            $p[] = 'Ligne '.M\LigneBudgetaire::find($f['ligne_id'])?->code;
        }
        if (! empty($f['element_id'])) {
            $p[] = M\ElementVersion::where('ptba_element_id', $f['element_id'])->latest('id')->first()?->libelle;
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
            [SituationService::DIMENSIONS[$dimension], 'texte'], ['Crédits', 'montant'], ['Engagé', 'montant'], ['Ordonnancé', 'montant'],
            ['Décaissé', 'montant'], ['Disponible', 'montant'], ['Taux d\'engagement', 'taux'], ['Taux de décaissement', 'taux'],
        ], $this->situation->parDimension($lignes, $dimension)->map(fn ($g) => array_merge([$g['libelle']], $colonnes($g['totaux'])))->all(),
            array_merge(['TOTAL'], $colonnes($t)));
    }

    /** Une ligne par activité : crédits, engagé, décaissé et disponible de chaque source, puis totaux de l'activité. */
    private function activiteSource(string $titre, string $sousTitre, array $f): Etat
    {
        $c = $this->suiviFinancier->croise($this->situation->lignes($f));
        $colonnes = fn (array $x) => [$x['credit'], $x['engage'], $x['paye'], $x['disponible']];
        $entetes = [['Activité', 'texte']];
        foreach ($c['sources'] as $s) {
            foreach (['Crédits', 'Engagé', 'Décaissé', 'Disponible'] as $m) {
                $entetes[] = [$s->code.' · '.$m, 'montant'];
            }
        }
        $total = fn (array $x) => [$x['credit'], $x['engage'], $x['mandate'], $x['paye'], $x['disponible'], $x['taux_engagement'], $x['taux_decaissement']];
        $entetes = array_merge($entetes, [['Crédits', 'montant'], ['Engagé', 'montant'], ['Ordonnancé', 'montant'], ['Décaissé', 'montant'], ['Disponible', 'montant'], ['Taux d\'engagement', 'taux'], ['Taux de décaissement', 'taux']]);
        $ligne = fn (string $libelle, array $parSource, array $t) => array_merge([$libelle], ...array_merge(array_map(fn ($s) => $colonnes($parSource[$s->id]), $c['sources']->all()), [$total($t)]));

        return new Etat($titre, $sousTitre, $entetes, array_map(fn ($r) => $ligne($r['libelle'], $r['par_source'], $r['totaux']), $c['lignes']), $ligne('TOTAL', $c['par_source'], $c['totaux']));
    }

    /** Arbre consolidé : chaque niveau est la somme de ses sous-niveaux, les taux sont calculés sur les cumuls. */
    private function consolidation(string $titre, string $sousTitre, array $f): Etat
    {
        $lignes = $this->situation->lignes($f);
        $total = fn (array $x) => [$x['credit'], $x['engage'], $x['mandate'], $x['paye'], $x['disponible'], $x['taux_engagement'], $x['taux_decaissement']];
        $niveaux = ['ptba' => 'PTBA', 'hors' => 'Hors PTBA', 'composante' => 'Composante', 'activite' => 'Activité', 'propre' => ''];
        $rows = array_map(fn ($n) => array_merge([str_repeat('   ', $n['niveau']).$n['libelle'], $niveaux[$n['type']] ?? $n['type']], $total($n['totaux'])), SuiviService::aplatir($this->suiviFinancier->arbre($lignes)));

        return new Etat($titre, $sousTitre, [
            ['Intitulé', 'texte'], ['Niveau', 'texte'], ['Crédits', 'montant'], ['Engagé', 'montant'], ['Ordonnancé', 'montant'], ['Décaissé', 'montant'], ['Disponible', 'montant'],
            ['Taux d\'engagement', 'taux'], ['Taux de décaissement', 'taux'],
        ], $rows, array_merge(['TOTAL', ''], $total($this->situation->totaux($lignes))));
    }

    /** Saisies (ou crédits) qui composent un montant de la situation ; le total est celui de l'écran. */
    private function detail(string $titre, string $sousTitre, array $f): Etat
    {
        $mesure = $f['mesure'] ?? null;
        RegleMetier::si(! in_array($mesure, ['credit', 'engage', 'mandate', 'paye', 'attente'], true), 'Choisissez un montant à détailler.');
        $titre = SuiviService::MESURES[$mesure].' : détail';
        if ($mesure === 'credit') {
            $d = app(SituationRepositoryInterface::class)->detailCredits($f, 100000);
            $codes = M\SourceFinancement::pluck('code', 'id');

            return new Etat($titre, $sousTitre, [['Ligne', 'texte'], ['Intitulé', 'texte'], ['Source', 'texte'], ['Crédit', 'montant']],
                $d['page']->map(fn ($c) => [$c->ligne_code, $c->ligne_libelle, $codes[$c->source_id] ?? '', Argent::str((string) $c->montant)])->all(), ['TOTAL', '', '', $d['total']]);
        }
        $d = app(SituationRepositoryInterface::class)->detailEvenements($mesure, $f, 100000);
        $codes = M\SourceFinancement::pluck('code', 'id');

        return new Etat($titre, $sousTitre, [
            ['Dépense', 'texte'], ['Phase', 'texte'], ['Nature', 'texte'], ['Date', 'texte'], ['Ligne', 'texte'], ['Source', 'texte'], ['Bénéficiaire', 'texte'], ['Objet', 'texte'],
            ['Montant saisi', 'texte'], ['Montant FCFA', 'montant'], ['Statut', 'texte'],
        ], $d['page']->map(fn ($e) => [$e->reference, $e->phase_libelle, M\Evenement::NATURES[$e->nature], Carbon::parse($e->date_evenement)->format('d/m/Y'),
            $e->ligne_code, $codes[$e->source_id] ?? '', $e->beneficiaire, $e->objet,
            $e->devise_code && $e->devise_code !== M\Devise::REFERENCE ? Argent::formatDevise(Argent::str((string) $e->montant_devise), $e->devise_code) : '',
            Argent::str((string) $e->montant), M\Evenement::STATUTS[$e->statut]])->all(),
            ['TOTAL', '', '', '', '', '', '', '', '', $d['total'], '']);
    }

    private function financements(string $titre, string $sousTitre, array $f): Etat
    {
        $lignes = $this->situation->lignes($f);
        $t = $this->situation->totaux($lignes);
        $colonnes = fn (array $x) => [$x['credit'], Argent::taux($x['credit'], $t['credit']), $x['engage'], $x['mandate'], $x['paye'], $x['disponible']];

        return new Etat($titre, $sousTitre, [
            ['Source', 'texte'], ['Contribution', 'montant'], ['Part', 'taux'], ['Engagé', 'montant'], ['Ordonnancé', 'montant'], ['Décaissé', 'montant'], ['Solde disponible', 'montant'],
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

    /** Dépenses visibles selon les filtres de situation (mêmes critères que les indicateurs). */
    /** Sources retenues par les filtres « source » et « bailleur » ; null sans filtre. */
    private function sourcesFiltrees(array $f): ?array
    {
        if (empty($f['source_id']) && empty($f['bailleur_id'])) {
            return null;
        }

        return M\SourceFinancement::query()->when($f['source_id'] ?? null, fn ($q, $v) => $q->whereKey($v))
            ->when($f['bailleur_id'] ?? null, fn ($q, $v) => $q->where('bailleur_id', $v))->pluck('id')->all();
    }

    private function requeteDepenses(array $f)
    {
        return M\Operation::query()
            ->when($f['exercice_id'] ?? null, fn ($q, $v) => $q->where('exercice_id', $v))
            ->when($f['direction_id'] ?? null, fn ($q, $v) => $q->where('direction_id', $v))
            ->when(isset($f['directions']), fn ($q) => $q->whereIn('direction_id', $f['directions'] ?: [0]))
            ->when($f['ptba_id'] ?? null, fn ($q, $v) => $q->where('ptba_id', $v))
            ->when($this->sourcesFiltrees($f) !== null, fn ($q) => $q->whereIn('id', M\Evenement::whereIn('source_id', $this->sourcesFiltrees($f))->select('operation_id')))
            ->when($f['rattachement'] ?? null, fn ($q, $v) => $q->where('rattachement', $v))
            ->when($f['pip'] ?? null, fn ($q, $v) => $q->where('inscrit_pip', $v === 'oui'));
    }

    /**
     * Saisies d'un type de phase, à leur date (rectifications et annulations comprises).
     * Les saisies rejetées, retirées ou en attente restent listées avec leur statut mais ne comptent pas.
     */
    private function saisies(string $titre, string $sousTitre, array $f, string $type): Etat
    {
        $liste = M\Evenement::whereIn('operation_id', $this->requeteDepenses($f)->select('id'))->where('type_phase', $type)
            ->when($this->sourcesFiltrees($f) !== null, fn ($q) => $q->whereIn('source_id', $this->sourcesFiltrees($f)))
            ->when($f['date_du'] ?? null, fn ($q, $d) => $q->whereDate('date_evenement', '>=', $d))
            ->when($f['date_au'] ?? null, fn ($q, $d) => $q->whereDate('date_evenement', '<=', $d))
            ->with(['source', 'operation.ptba', 'operation.categorie', 'operation.ligne', 'compte'])->orderBy('date_evenement')->orderBy('id')->get();
        $paiement = $type === 'decaissement';
        $colonnes = array_merge([['Dépense', 'texte'], ['N°', 'texte'], ['Nature', 'texte'], ['Date', 'texte'], ['PTBA / catégorie', 'texte'], ['Ligne', 'texte'], ['Source', 'texte'], ['Bénéficiaire', 'texte']],
            $paiement ? [['Mode', 'texte'], ['Transaction', 'texte']] : [['Objet', 'texte']], [['Montant', 'montant'], ['Statut', 'texte']]);
        $lignes = $liste->map(fn ($e) => array_merge([$e->operation->reference, (string) $e->id, M\Evenement::NATURES[$e->nature], $e->date_evenement->format('d/m/Y'),
            $e->operation->ptba?->code ?? $e->operation->categorie?->libelle, $e->operation->ligne->code, $e->source->code, $e->operation->beneficiaire],
            $paiement ? [M\Evenement::MODES_PAIEMENT[$e->mode_paiement] ?? '', $e->reference_transaction] : [$e->operation->objet],
            [$e->montant, M\Evenement::STATUTS[$e->statut]]))->all();
        $vides = array_fill(0, count($colonnes) - 3, '');

        return new Etat($titre, $sousTitre, $colonnes, $lignes,
            array_merge(['TOTAL (validé)'], $vides, [Argent::somme($liste->where('statut', 'valide')->pluck('montant')), '']));
    }

    /** Dépenses et leurs montants validés par phase. */
    private function depenses(string $titre, string $sousTitre, array $f): Etat
    {
        $liste = $this->requeteDepenses($f)->with(['source', 'sourcesUtilisees', 'ligne', 'ptba', 'categorie'])->orderBy('reference')->get();
        $m = app(CreditRepositoryInterface::class)->parOperation($liste->pluck('id')->all(), $this->sourcesFiltrees($f));
        $total = fn ($c) => Argent::somme(array_column($m, $c));

        return new Etat($titre, $sousTitre, [
            ['Référence', 'texte'], ['PTBA / catégorie', 'texte'], ['Ligne', 'texte'], ['Source', 'texte'], ['Bénéficiaire', 'texte'], ['Objet', 'texte'], ['PIP', 'texte'],
            ['Engagé', 'montant'], ['Ordonnancé', 'montant'], ['Décaissé', 'montant'],
        ], $liste->map(fn ($e) => [$e->reference, $e->ptba?->code ?? $e->categorie?->libelle, $e->ligne->code, $e->codesSources(), $e->beneficiaire, $e->objet, $e->inscrit_pip ? 'Oui' : 'Non',
            $m[$e->id]['engage'], $m[$e->id]['mandate'], $m[$e->id]['paye']])->all(),
            ['TOTAL', '', '', '', '', '', '', $total('engage'), $total('mandate'), $total('paye')]);
    }

    /**
     * Dépenses non intégralement décaissées : montant validé de la première phase du circuit moins le décaissé.
     * Affichées, sans report ni annulation automatique.
     */
    private function nonSoldes(string $titre, string $sousTitre, array $f): Etat
    {
        $lignes = [];
        $totaux = ['0', '0', '0', '0'];
        $liste = $this->requeteDepenses($f)->with(['source', 'sourcesUtilisees', 'ptba', 'exercice'])->orderBy('reference')->get();
        $m = app(CreditRepositoryInterface::class)->parOperation($liste->pluck('id')->all(), $this->sourcesFiltrees($f));
        $premieres = M\Evenement::whereIn('operation_id', $liste->pluck('id')->all() ?: [0])->where('statut', 'valide')
            ->when($this->sourcesFiltrees($f) !== null, fn ($q) => $q->whereIn('source_id', $this->sourcesFiltrees($f)))
            ->whereRaw('evenements.ordre_phase = (SELECT MIN(cp.ordre) FROM circuit_phases cp JOIN operations o ON o.circuit_version_id = cp.circuit_version_id WHERE o.id = evenements.operation_id)')
            ->toBase()->groupBy('operation_id')->selectRaw('operation_id, SUM(montant) as total')->pluck('total', 'operation_id');
        foreach ($liste as $e) {
            $lance = Argent::str((string) ($premieres[$e->id] ?? '0'));
            $reste = Argent::moins($lance, $m[$e->id]['paye']);
            if (! Argent::positif($reste)) {
                continue;
            }
            $valeurs = [$lance, $m[$e->id]['mandate'], $m[$e->id]['paye'], $reste];
            $lignes[] = array_merge([$e->reference, $e->exercice->annee, $e->ptba?->code ?? 'Hors PTBA', $e->codesSources(), $e->beneficiaire], $valeurs);
            foreach ($valeurs as $i => $v) {
                $totaux[$i] = Argent::plus($totaux[$i], $v);
            }
        }

        return new Etat($titre, $sousTitre, [['Référence', 'texte'], ['Exercice', 'texte'], ['Rattachement', 'texte'], ['Source', 'texte'], ['Bénéficiaire', 'texte'], ['Première phase', 'montant'], ['Ordonnancé', 'montant'], ['Décaissé', 'montant'], ['Non soldé', 'montant']],
            $lignes, array_merge(['TOTAL', '', '', '', ''], $totaux));
    }

    /**
     * Saisies validées faites en devise étrangère : montant saisi, contre-valeur en FCFA et taux moyen pondéré
     * (somme des contre-valeurs / somme des montants en devise, calculé sur les cumuls).
     */
    private function devises(string $titre, string $sousTitre, array $f): Etat
    {
        $liste = M\Evenement::whereIn('operation_id', $this->requeteDepenses($f)->select('id'))->where('statut', 'valide')
            ->when($this->sourcesFiltrees($f) !== null, fn ($q) => $q->whereIn('source_id', $this->sourcesFiltrees($f)))
            ->when($f['date_du'] ?? null, fn ($q, $d) => $q->whereDate('date_evenement', '>=', $d))
            ->when($f['date_au'] ?? null, fn ($q, $d) => $q->whereDate('date_evenement', '<=', $d))
            ->whereHas('devise', fn ($q) => $q->where('code', '<>', M\Devise::REFERENCE))->with('devise')->get();
        $rows = $liste->groupBy('devise_id')->map(function ($g) {
            $devise = Argent::somme($g->pluck('montant_devise'));
            $xof = Argent::somme($g->pluck('montant'));
            $taux = Argent::cmp($devise, 0) === 0 ? null : Argent::d($xof)->dividedBy(Argent::d($devise), 6, RoundingMode::HalfUp)->toString();

            return [$g->first()->devise->code.' — '.$g->first()->devise->libelle, $g->count(), $devise, $xof, $taux];
        })->sortBy(0)->values();

        return new Etat($titre, $sousTitre, [['Devise', 'texte'], ['Saisies', 'nombre'], ['Montant en devise', 'montant'], ['Contre-valeur (FCFA)', 'montant'], ['Taux moyen pondéré', 'nombre']],
            $rows->all(), ['TOTAL (FCFA)', $rows->sum(1), '', Argent::somme($rows->pluck(3)), '']);
    }

    /** Saisies qui attendent leur validation : elles réservent leur montant sans le compter. */
    private function enAttente(string $titre, string $sousTitre, array $f): Etat
    {
        $liste = M\Evenement::whereIn('operation_id', $this->requeteDepenses($f)->select('id'))->where('statut', 'en_attente')
            ->when($this->sourcesFiltrees($f) !== null, fn ($q) => $q->whereIn('source_id', $this->sourcesFiltrees($f)))
            ->with(['operation', 'phase', 'saisisseur', 'devise'])->oldest('id')->get();
        $rows = $liste->map(fn ($e) => [$e->operation->reference, $e->phase?->libelle, M\Evenement::NATURES[$e->nature], $e->saisisseur?->name, $e->date_evenement->format('d/m/Y'),
            (int) $e->created_at->diffInDays(now()), $e->devise && $e->devise->code !== M\Devise::REFERENCE ? Argent::formatDevise($e->montant_devise, $e->devise->code) : '', $e->montant]);

        return new Etat($titre, $sousTitre, [['Dépense', 'texte'], ['Phase', 'texte'], ['Nature', 'texte'], ['Saisi par', 'texte'], ['Date', 'texte'], ['Attente (jours)', 'nombre'], ['Montant saisi', 'texte'], ['Montant (FCFA)', 'montant']],
            $rows->all(), ['TOTAL réservé', '', '', '', '', '', '', Argent::somme($rows->pluck(7))]);
    }

    /**
     * Dépenses inscrites au PIP, par rubrique de la nomenclature, puis dépenses hors PIP : la somme des lignes est le
     * total des dépenses filtrées. L'inscription au PIP est indépendante du rattachement au PTBA.
     */
    private function pipRubriques(string $titre, string $sousTitre, array $f): Etat
    {
        $liste = $this->requeteDepenses($f)->get();
        $m = app(CreditRepositoryInterface::class)->parOperation($liste->pluck('id')->all(), $this->sourcesFiltrees($f));
        $rubriques = M\RubriquePip::pluck('libelle', 'id');
        $groupes = $liste->groupBy(fn ($o) => $o->inscrit_pip ? 'P'.($o->rubrique_pip_id ?? 0) : 'H');
        $rows = $groupes->map(function ($g, $cle) use ($m, $rubriques) {
            $somme = fn ($c) => Argent::somme($g->map(fn ($x) => $m[$x->id][$c]));
            $nom = $cle === 'H' ? 'Hors PIP' : ($rubriques[(int) substr($cle, 1)] ?? 'Inscrit au PIP, sans rubrique');

            return [($cle === 'H' ? 'Hors PIP' : 'Inscrit au PIP'), $nom, $g->count(), $somme('engage'), $somme('mandate'), $somme('paye')];
        })->sortBy(fn ($r) => ($r[0] === 'Hors PIP' ? '2' : '1').mb_strtolower($r[1]))->values();
        $total = fn (int $i) => Argent::somme($rows->pluck($i));

        return new Etat($titre, $sousTitre, [['Inscription', 'texte'], ['Rubrique', 'texte'], ['Dépenses', 'nombre'], ['Engagé', 'montant'], ['Ordonnancé', 'montant'], ['Décaissé', 'montant']],
            $rows->all(), ['TOTAL', '', $rows->sum(2), $total(3), $total(4), $total(5)]);
    }

    /**
     * Engagé, ordonnancé et décaissé par tiers : fournisseur, bénéficiaire enregistré ou bénéficiaire en texte libre
     * (regroupé sur son libellé). La somme des lignes est le total des dépenses filtrées.
     */
    private function tiers(string $titre, string $sousTitre, array $f): Etat
    {
        $liste = $this->requeteDepenses($f)->get();
        $m = app(CreditRepositoryInterface::class)->parOperation($liste->pluck('id')->all(), $this->sourcesFiltrees($f));
        $groupes = $liste->groupBy(fn ($o) => $o->fournisseur_id ? 'F'.$o->fournisseur_id : ($o->beneficiaire_id ? 'B'.$o->beneficiaire_id : 'L'.mb_strtolower(trim($o->beneficiaire))));
        $rows = $groupes->map(function ($g) use ($m) {
            $o = $g->first();
            $type = $o->fournisseur_id ? 'Fournisseur' : ($o->beneficiaire_id ? 'Bénéficiaire enregistré' : 'Texte libre');
            $somme = fn ($c) => Argent::somme($g->map(fn ($x) => $m[$x->id][$c]));
            $engage = $somme('engage');
            $paye = $somme('paye');

            return [$type, $o->beneficiaire, $g->count(), $engage, $somme('mandate'), $paye, Argent::moins($engage, $paye)];
        })->sortBy(fn ($r) => $r[0].'|'.mb_strtolower($r[1]))->values();
        $total = fn (int $i) => Argent::somme($rows->pluck($i));

        return new Etat($titre, $sousTitre, [['Type de tiers', 'texte'], ['Nom', 'texte'], ['Dépenses', 'nombre'], ['Engagé', 'montant'], ['Ordonnancé', 'montant'], ['Décaissé', 'montant'], ['Engagé non décaissé', 'montant']],
            $rows->all(), ['TOTAL', '', $rows->sum(2), $total(3), $total(4), $total(5), $total(6)]);
    }

    /** Avancement physique comparé à l'avancement financier, par composante et activité. */
    private function ecarts(string $titre, array $f): Etat
    {
        $ptba = M\Ptba::findOrFail($f['ptba_id'] ?? 0);
        RegleMetier::si(! $ptba->version_en_vigueur_id, 'Aucune version.');
        $e = app(EcartsService::class)->construire($ptba);
        $colonnes = fn (array $x) => [$x['cout'], $x['paye'], $x['physique'], $x['financier'], $x['ecart'], $x['alerte'] ? EcartsService::ALERTES[$x['alerte']] : ''];

        return new Etat($titre, $ptba->code.' — '.$ptba->intitule.' · alerte au-delà de '.EcartsService::SEUIL.' points d\'écart',
            [['Élément', 'texte'], ['Type', 'texte'], ['Coût prévu', 'montant'], ['Décaissé', 'montant'], ['Physique', 'taux'], ['Financier', 'taux'], ['Écart (points)', 'taux'], ['Alerte', 'texte']],
            array_map(fn ($l) => array_merge([str_repeat('   ', $l['niveau']).$l['noeud']->code.' — '.$l['noeud']->libelle, $l['type'] === 'activite' ? 'Activité' : 'Composante'], $colonnes($l)), $e['lignes']),
            array_merge(['TOTAL', ''], $colonnes($e['total'])));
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
