<?php

namespace App\Http\Controllers;

use App\Enums\StatutPtba;
use App\Http\Requests\PtbaRequest;
use App\Imports\ModelePtbaExcel;
use App\Models\Direction;
use App\Models\Exercice;
use App\Models\ProgrammationFinanciere;
use App\Models\Projet;
use App\Models\Ptba;
use App\Models\PtbaVersion;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\IndicateursService;
use App\Services\Ptba\ArbreBudgetaire;
use App\Services\Ptba\CoherencePtba;
use App\Services\Ptba\PlafondsParSource;
use App\Services\Ptba\PtbaService;
use App\Services\Ptba\SuiviPhysiqueService;
use App\Support\Argent;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\RegleMetier;
use App\Support\Regles;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PtbaController extends Controller
{
    public function __construct(private readonly PtbaService $service) {}

    public function index(Request $request, SituationRepositoryInterface $situation, IndicateursService $indicateurs)
    {
        $exercice = $this->exerciceFiltre($request);
        $directions = $request->user()->directionsPour('ptba.consulter');
        $ptbas = Ptba::with(['exercice', 'direction', 'responsable', 'versions', 'projet'])
            ->when($exercice, fn ($q) => $q->where('exercice_id', $exercice))
            ->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))
            ->when($request->query('direction_id'), fn ($q, $v) => $q->where('direction_id', $v))
            ->when($request->query('statut'), fn ($q, $v) => $q->where('statut', $v))
            ->when($request->query('projet_id'), fn ($q, $v) => $v === 'hors' ? $q->whereNull('projet_id') : $q->where('projet_id', $v))
            ->orderBy('code')->paginate(25)->withQueryString();
        $execution = $indicateurs->grouper($situation->lignes(['exercice_id' => $exercice, 'rattachement' => 'ptba']), 'ptba_id');

        return view('ptbas.index', [
            'ptbas' => $ptbas, 'execution' => $execution, 'exerciceId' => $exercice,
            'exercices' => Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'directions' => Direction::orderBy('code')->pluck('libelle', 'id'),
            'projets' => ['hors' => 'PTBA hors projet'] + Projet::orderBy('code')->pluck('code', 'id')->all(),
        ]);
    }

    private function formulaire(Ptba $ptba)
    {
        return view('ptbas.form', [
            'ptba' => $ptba,
            'exercices' => Exercice::whereIn('statut', ['preparation', 'ouvert'])->orderByDesc('annee')->pluck('annee', 'id'),
            'directions' => Direction::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'utilisateurs' => User::query()->deLOrganisation()->where('actif', true)->orderBy('name')->pluck('name', 'id'),
            // Projets en cours, plus le projet actuel du PTBA s'il a été clôturé depuis.
            'projets' => Projet::where(fn ($q) => $q->where('statut', 'en_cours')->orWhere('id', $ptba->projet_id))->orderBy('code')->get()
                ->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->intitule]),
        ]);
    }

    public function create(Request $request)
    {
        Droits::exiger($request->user(), 'ptba.saisir');

        return $this->formulaire(new Ptba(['exercice_id' => self::exerciceActif()?->id]));
    }

    public function store(PtbaRequest $request)
    {
        $ptba = $this->service->creer($request->validated(), $request->user());

        return $this->succes('PTBA créé : ajoutez ses composantes (avec leur budget), puis leurs activités.', route('ptbas.show', [$ptba, 'onglet' => 'plan']));
    }

    private function exigerAcces(Ptba $ptba, Request $request): void
    {
        Droits::exiger($request->user(), 'ptba.consulter', $ptba->direction_id);
    }

    public function show(Request $request, Ptba $ptba, SituationRepositoryInterface $situation, IndicateursService $indicateurs, CoherencePtba $coherence, SuiviPhysiqueService $suivi)
    {
        $this->exigerAcces($ptba, $request);
        $ptba->load(['exercice', 'direction', 'responsable', 'versions']);
        // La version affichée est le budget actualisé ; le budget initial figé reste consultable.
        $version = $request->query('version')
            ? PtbaVersion::where('ptba_id', $ptba->id)->findOrFail($request->query('version'))
            : $ptba->versionCourante();
        $onglet = in_array($request->query('onglet'), ['plan', 'synthese', 'budget', 'suivi', 'gestion'], true) ? $request->query('onglet') : 'plan';
        $modifiable = $version->modifiable() && $request->user()->peut('ptba.saisir', $ptba->direction_id) && ! Tenant::lectureSeule();

        $donnees = compact('ptba', 'version', 'onglet', 'modifiable');
        $donnees['sources'] = SourceFinancement::orderBy('code')->get()->keyBy('id');
        $donnees['noeuds'] = $version->elements()->with(['element', 'responsable'])->get();
        $donnees['couts'] = $version->couts()->with('ligne')->get();
        $donnees['credits'] = $version->credits()->get();
        $donnees['annonces'] = $version->financements()->get();
        $donnees['anomalies'] = $version->modifiable() ? $coherence->controler($version) : [];
        $lignes = $situation->lignes(['ptba_id' => $ptba->id]);
        $donnees['totaux'] = $indicateurs->totaux($lignes);
        $donnees['parSource'] = $indicateurs->grouper($lignes, 'source_id');
        $activites = $suivi->activites($version);
        $donnees['activites'] = $activites;
        $donnees['tauxPhysique'] = $suivi->tauxGlobal($activites);
        $donnees['exercicesDuplication'] = Exercice::whereIn('statut', ['preparation', 'ouvert'])->where('id', '!=', $ptba->exercice_id)->orderByDesc('annee')->pluck('annee', 'id');
        $donnees['totalCredits'] = Argent::somme($donnees['credits']->pluck('montant'));
        $donnees['initial'] = $ptba->budgetInitial();
        if ($onglet === 'plan') {
            $donnees['arbre'] = app(ArbreBudgetaire::class)->construire($ptba, $version, $lignes);
        }
        if ($onglet === 'budget') {
            $donnees['repartition'] = app(PlafondsParSource::class)->situation($version);
            $donnees['niveaux'] = self::aplatir($donnees['repartition']['noeuds']);
        }
        if ($onglet === 'suivi') {
            // Programmation financière comparée aux décaissements confirmés du mois, dans l'exercice du PTBA.
            $donnees['programmationFinanciere'] = ProgrammationFinanciere::where('ptba_version_id', $version->id)->get()
                ->groupBy('ptba_element_id')->map(fn ($g) => $g->pluck('montant', 'mois')->all());
            $donnees['decaisseParMois'] = $situation->payeParElementEtMois(['ptba_id' => $ptba->id,
                'date_du' => $ptba->exercice->date_debut->toDateString(), 'date_au' => $ptba->exercice->date_fin->toDateString()]);
        }

        return view('ptbas.show', $donnees);
    }

    /** Éléments dans l'ordre de l'arbre (parents avant enfants), avec leur profondeur. */
    private static function aplatir($noeuds): array
    {
        $parParent = $noeuds->sortBy([['ordre', 'asc'], ['code', 'asc']])->groupBy(fn ($n) => $n->parent_element_id ?? 0);
        $liste = [];
        $parcourir = function (int $parent, int $profondeur) use (&$parcourir, &$liste, $parParent) {
            foreach ($parParent->get($parent, []) as $n) {
                $liste[] = ['noeud' => $n, 'profondeur' => $profondeur];
                $parcourir($n->ptba_element_id, $profondeur + 1);
            }
        };
        $parcourir(0, 0);

        return $liste;
    }

    public function excel(Request $request, Ptba $ptba, ModelePtbaExcel $classeur)
    {
        $this->exigerAcces($ptba, $request);
        Droits::exiger($request->user(), 'reporting.exporter', $ptba->direction_id);
        Journal::tracer('export', $ptba, null, ['etat' => 'ptba-excel', 'format' => 'xlsx']);

        return response()->download($classeur->exporter($ptba->load('exercice')), Str::slug($ptba->code).'.xlsx')->deleteFileAfterSend();
    }

    public function edit(Request $request, Ptba $ptba)
    {
        Droits::exiger($request->user(), 'ptba.saisir', $ptba->direction_id);

        return $this->formulaire($ptba);
    }

    public function update(PtbaRequest $request, Ptba $ptba)
    {
        $this->service->modifier($ptba, $request->validated(), $request->user());

        return $this->succes('PTBA mis à jour.', route('ptbas.show', $ptba));
    }

    /** Gel du budget initial, clôture, réouverture, archivage et duplication. */
    public function action(Request $request, Ptba $ptba)
    {
        $this->exigerAcces($ptba, $request);
        $d = $request->validate([
            'action' => ['required', 'in:figer,cloturer,rouvrir,archiver,dupliquer'],
            'motif' => ['nullable', 'string', 'max:2000'],
            'exercice_id' => ['nullable', Regles::existe('exercices_budgetaires')], 'code' => ['nullable', 'string', 'max:40'],
        ]);
        $u = $request->user();
        $motif = ($d['motif'] ?? '') ?: null;
        $url = route('ptbas.show', [$ptba, 'onglet' => 'gestion']);

        switch ($d['action']) {
            case 'figer': $this->service->figerBudgetInitial($ptba, $u);
                $message = 'Budget initial figé : le PTBA reste modifiable et les écarts sont affichés.';
                $url = route('ptbas.show', $ptba);
                break;
            case 'cloturer': $this->service->changerStatut($ptba, StatutPtba::Cloture, $u, $motif);
                $message = 'PTBA clôturé : plus aucune saisie.';
                break;
            case 'rouvrir': $this->service->changerStatut($ptba, StatutPtba::EnCours, $u, $motif);
                $message = 'PTBA rouvert.';
                break;
            case 'archiver': $this->service->changerStatut($ptba, StatutPtba::Archive, $u);
                $message = 'PTBA archivé.';
                break;
            default:
                RegleMetier::si(empty($d['exercice_id']) || empty($d['code']), 'Indiquez l\'exercice cible et le nouveau code.');
                $copie = $this->service->dupliquer($ptba, Exercice::findOrFail($d['exercice_id']), $d['code'], $u);
                $message = 'PTBA dupliqué, sans aucune dépense ni réalisation.';
                $url = route('ptbas.show', $copie);
        }

        return $this->succes($message, $url);
    }
}
