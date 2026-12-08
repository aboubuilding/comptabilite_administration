<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjetRequest;
use App\Http\Requests\StatutProjetRequest;
use App\Models\Direction;
use App\Models\Projet;
use App\Models\PtbaVersion;
use App\Models\RubriquePip;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\IndicateursService;
use App\Services\ProjetService;
use App\Support\Argent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Projets PIP : liste, fiche (PTBA par exercice, budget programmé, exécution), saisie, clôture. */
class ProjetController extends Controller
{
    public function __construct(private readonly ProjetService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Projet::class);
        $exercice = self::exerciceActif();
        $projets = Projet::with(['rubrique', 'direction'])->withCount('ptbas')
            ->when($request->query('statut'), fn ($q, $v) => $q->where('statut', $v))
            ->when($request->query('rubrique_pip_id'), fn ($q, $v) => $q->where('rubrique_pip_id', $v))
            ->when($request->query('direction_id'), fn ($q, $v) => $q->where('direction_id', $v))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('code', 'like', "%$s%")->orWhere('intitule', 'like', "%$s%")))
            ->orderBy('code')->paginate(25)->withQueryString();

        // Budgets en vigueur des PTBA, agrégés en une requête pour la page (pas de N+1).
        $budgets = PtbaVersion::query()->join('ptbas', 'ptbas.version_en_vigueur_id', '=', 'ptba_versions.id')
            ->whereIn('ptbas.projet_id', $projets->pluck('id'))->groupBy('ptbas.projet_id')
            ->selectRaw('ptbas.projet_id, SUM(ptba_versions.budget_total) AS programme, SUM(CASE WHEN ptbas.exercice_id = ? THEN ptba_versions.budget_total ELSE 0 END) AS exercice', [$exercice?->id ?? 0])
            ->get()->keyBy('projet_id');

        return view('projets.index', [
            'projets' => $projets, 'budgets' => $budgets, 'exercice' => $exercice,
            'rubriques' => RubriquePip::orderBy('code')->pluck('libelle', 'id'),
            'directions' => Direction::orderBy('code')->pluck('libelle', 'id'),
        ]);
    }

    public function show(Projet $projet, SituationRepositoryInterface $situation, IndicateursService $indicateurs)
    {
        Gate::authorize('view', $projet);
        $projet->load(['rubrique', 'direction']);
        $ptbas = $projet->ptbas()->with(['exercice', 'versionEnVigueur', 'direction'])->get()->sortBy('exercice.annee');
        $execution = $ptbas->isEmpty() ? collect()
            : $indicateurs->grouper($situation->lignes(['rattachement' => 'ptba'])->whereIn('ptba_id', $ptbas->pluck('id')), 'ptba_id');
        $programme = $projet->budgetProgramme();

        return view('projets.show', [
            'projet' => $projet, 'ptbas' => $ptbas, 'execution' => $execution,
            'programme' => $programme, 'reste' => Argent::moins($projet->cout_total, $programme),
        ]);
    }

    private function formulaire(Projet $projet)
    {
        return view('projets.form', [
            'projet' => $projet,
            'rubriques' => RubriquePip::where('actif', true)->orWhere('id', $projet->rubrique_pip_id)->orderBy('code')->get()->mapWithKeys(fn ($r) => [$r->id => $r->code.' — '.$r->libelle]),
            'directions' => Direction::where('actif', true)->orWhere('id', $projet->direction_id)->orderBy('code')->pluck('libelle', 'id'),
        ]);
    }

    public function create()
    {
        Gate::authorize('create', Projet::class);

        return $this->formulaire(new Projet);
    }

    public function store(ProjetRequest $request)
    {
        $projet = $this->service->enregistrer($request->validated(), $request->user());

        return $this->succes('Projet créé. Rattachez-y ses PTBA, un par exercice.', route('projets.show', $projet));
    }

    public function edit(Projet $projet)
    {
        Gate::authorize('update', $projet);

        return $this->formulaire($projet);
    }

    public function update(ProjetRequest $request, Projet $projet)
    {
        $this->service->enregistrer($request->validated(), $request->user(), $projet);

        return $this->succes('Projet mis à jour.', route('projets.show', $projet));
    }

    public function statut(StatutProjetRequest $request, Projet $projet)
    {
        $this->service->changerStatut($projet, $request->validated('statut'), $request->validated('motif'), $request->user());

        return $this->succes($request->validated('statut') === 'cloture' ? 'Projet clôturé.' : 'Projet rouvert.', route('projets.show', $projet));
    }
}
