<?php

namespace App\Http\Controllers;

use App\Http\Requests\CircuitPhaseRequest;
use App\Http\Requests\CircuitRequest;
use App\Models\Circuit;
use App\Models\CircuitPhase;
use App\Models\CircuitVersion;
use App\Services\Circuits\CircuitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Circuits de la dépense : liste, fiche (versions et phases), brouillon, publication, activation (lot 5). */
class CircuitController extends Controller
{
    public function __construct(private readonly CircuitService $service) {}

    public function index()
    {
        Gate::authorize('viewAny', Circuit::class);
        $circuits = Circuit::with(['versions.phases'])->orderBy('portee')->orderByDesc('actif')->orderBy('code')->get();

        return view('circuits.index', ['circuits' => $circuits]);
    }

    public function show(Request $request, Circuit $circuit)
    {
        Gate::authorize('view', $circuit);
        $versions = $circuit->versions()->with(['phases', 'publiePar'])->get();
        $version = $versions->firstWhere('id', $request->integer('version')) ?? $versions->firstWhere('statut', 'brouillon') ?? $versions->firstWhere('statut', 'publiee') ?? $versions->first();

        return view('circuits.show', [
            'circuit' => $circuit, 'versions' => $versions, 'version' => $version,
            'anomalies' => $version?->modifiable() ? $this->service->anomalies($version) : [],
        ]);
    }

    public function store(CircuitRequest $request)
    {
        $circuit = $this->service->creer($request->validated(), $request->user());

        return $this->succes('Circuit créé : composez ses phases, puis publiez-le.', route('circuits.show', $circuit));
    }

    public function update(CircuitRequest $request, Circuit $circuit)
    {
        $this->service->modifier($circuit, $request->validated(), $request->user());

        return $this->succes('Circuit mis à jour.', route('circuits.show', $circuit));
    }

    public function activer(Request $request, Circuit $circuit)
    {
        Gate::authorize('gerer', Circuit::class);
        $this->service->activer($circuit, $request->user());

        return $this->succes('Circuit actif pour les '.mb_strtolower(Circuit::PORTEES[$circuit->portee]).'.', route('circuits.show', $circuit));
    }

    public function nouvelleVersion(Request $request, Circuit $circuit)
    {
        Gate::authorize('gerer', Circuit::class);
        $version = $this->service->nouvelleVersion($circuit, $request->user());

        return $this->succes('Version '.$version->numero.' créée en brouillon.', route('circuits.show', [$circuit, 'version' => $version->id]));
    }

    public function publier(Request $request, Circuit $circuit, CircuitVersion $version)
    {
        Gate::authorize('gerer', Circuit::class);
        abort_unless($version->circuit_id === $circuit->id, 404);
        $this->service->publier($version, $request->user());

        return $this->succes('Version '.$version->numero.' publiée.', route('circuits.show', [$circuit, 'version' => $version->id]));
    }

    public function abandonner(Request $request, Circuit $circuit, CircuitVersion $version)
    {
        Gate::authorize('gerer', Circuit::class);
        abort_unless($version->circuit_id === $circuit->id, 404);
        $this->service->abandonner($version, $request->user());

        return $this->succes('Brouillon abandonné.', route('circuits.show', $circuit));
    }

    public function ajouterPhase(CircuitPhaseRequest $request, Circuit $circuit, CircuitVersion $version)
    {
        abort_unless($version->circuit_id === $circuit->id, 404);
        $this->service->ajouterPhase($version, $request->validated(), $request->user());

        return $this->succes('Phase ajoutée.', route('circuits.show', [$circuit, 'version' => $version->id]));
    }

    public function modifierPhase(CircuitPhaseRequest $request, Circuit $circuit, CircuitPhase $phase)
    {
        abort_unless($phase->version->circuit_id === $circuit->id, 404);
        $this->service->modifierPhase($phase, $request->validated(), $request->user());

        return $this->succes('Phase modifiée.', route('circuits.show', [$circuit, 'version' => $phase->circuit_version_id]));
    }

    public function deplacerPhase(Request $request, Circuit $circuit, CircuitPhase $phase)
    {
        Gate::authorize('gerer', Circuit::class);
        abort_unless($phase->version->circuit_id === $circuit->id, 404);
        $this->service->deplacerPhase($phase, $request->input('sens') === 'haut' ? 'haut' : 'bas', $request->user());

        return $this->succes('Ordre des phases modifié.', route('circuits.show', [$circuit, 'version' => $phase->circuit_version_id]));
    }

    public function retirerPhase(Request $request, Circuit $circuit, CircuitPhase $phase)
    {
        Gate::authorize('gerer', Circuit::class);
        abort_unless($phase->version->circuit_id === $circuit->id, 404);
        $this->service->retirerPhase($phase, $request->user());

        return $this->succes('Phase retirée.', route('circuits.show', [$circuit, 'version' => $phase->circuit_version_id]));
    }
}
