<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ContexteOrganisation;
use App\Http\Requests\DecisionOrganisationRequest;
use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\User;
use App\Services\OrganisationService;
use App\Services\PlateformeTableauService;
use App\Support\Audit\Journal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Administrateur général : gère les organisations et peut agir dans chacune, en lecture et en écriture.
 * Toutes ses actions sont journalisées ; le journal de la plateforme couvre toutes les organisations.
 */
class PlateformeController extends Controller
{
    public function __construct(private readonly OrganisationService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Organisation::class);

        return view('plateforme.index', [
            'organisations' => Organisation::withCount('users')->when($request->query('statut'), fn ($q, $s) => $q->where('statut', $s))->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    /** Exécution consolidée de la plateforme et activité récente ; chaque consultation est journalisée. */
    public function tableau(PlateformeTableauService $tableau)
    {
        Gate::authorize('viewAny', Organisation::class);
        Journal::tracer('consultation_tableau_plateforme');

        return view('plateforme.tableau', $tableau->construire());
    }

    public function show(int $id)
    {
        $organisation = Organisation::with('adminPrincipal')->findOrFail($id);
        Gate::authorize('view', $organisation);

        return view('plateforme.show', compact('organisation'));
    }

    public function approuver(Request $request, int $id)
    {
        $organisation = Organisation::findOrFail($id);
        Gate::authorize('decider', $organisation);
        $this->service->approuver($organisation, $request->user());

        return $this->succes('Organisation activée.');
    }

    public function decision(DecisionOrganisationRequest $request, int $id)
    {
        $organisation = Organisation::findOrFail($id);
        Gate::authorize('decider', $organisation);
        $this->service->refuserOuSuspendre($organisation, $request->validated('statut'), $request->validated('motif'), $request->user());

        return $this->succes('Décision enregistrée.');
    }

    /** L'administrateur général entre dans une organisation pour y agir. */
    public function entrer(Request $request, int $id)
    {
        $organisation = Organisation::findOrFail($id);
        Gate::authorize('entrer', $organisation);
        $request->session()->put(ContexteOrganisation::SESSION, $organisation->id);
        Journal::tracer('entree_organisation', $organisation, null, null, null, $organisation->id);

        return redirect()->route('tableau-de-bord')->with('succes', 'Vous agissez maintenant dans '.$organisation->nom.'.');
    }

    public function quitter(Request $request)
    {
        $id = $request->session()->pull(ContexteOrganisation::SESSION);
        if ($id) {
            Journal::tracer('sortie_organisation', null, null, null, null, (int) $id);
        }

        return redirect()->route('plateforme.organisations.index');
    }

    /** Journal de toute la plateforme : qui a fait quoi, quand, dans quelle organisation. */
    public function journal(Request $request)
    {
        Gate::authorize('viewAll', JournalAudit::class);
        $f = $request->validate([
            'organisation_id' => ['nullable', 'integer'], 'user_id' => ['nullable', 'integer'], 'action' => ['nullable', 'string', 'max:60'],
            'objet_type' => ['nullable', 'string', 'max:60'], 'q' => ['nullable', 'string', 'max:100'],
            'date_du' => ['nullable', 'date'], 'date_au' => ['nullable', 'date'], 'administrateur_general' => ['nullable', 'boolean'],
        ]);
        $entrees = JournalAudit::with(['utilisateur', 'organisation'])
            ->when($f['organisation_id'] ?? null, fn ($q, $v) => $q->where('organisation_id', $v))
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($f['objet_type'] ?? null, fn ($q, $v) => $q->where('objet_type', $v))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('objet_libelle', 'like', "%$s%")->orWhere('motif', 'like', "%$s%")->orWhere('route', 'like', "%$s%")))
            ->when($f['date_du'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($f['date_au'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->when($request->boolean('administrateur_general'), fn ($q) => $q->where('par_administrateur_general', true))
            ->latest('id')->paginate(40)->withQueryString();

        return view('plateforme.journal', [
            'entrees' => $entrees,
            'organisations' => Organisation::orderBy('sigle')->pluck('sigle', 'id'),
            'utilisateurs' => User::orderBy('name')->get(['id', 'name', 'email'])->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->email.')']),
            'actions' => JournalAudit::query()->distinct()->orderBy('action')->pluck('action', 'action'),
            'types' => JournalAudit::query()->whereNotNull('objet_type')->distinct()->orderBy('objet_type')->pluck('objet_type', 'objet_type'),
        ]);
    }
}
