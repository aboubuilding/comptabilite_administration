<?php

namespace App\Http\Controllers;

use App\Models as M;
use App\Services\Execution\MobilisationService;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\Regles;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MobilisationController extends Controller
{
    public function __construct(private readonly MobilisationService $service) {}

    public function index(Request $request)
    {
        $exercice = $this->exerciceFiltre($request);
        $requete = M\Mobilisation::when($exercice, fn ($q) => $q->where('exercice_id', $exercice))
            ->when($request->query('source_id'), fn ($q, $v) => $q->where('source_id', $v))
            ->when($request->query('statut'), fn ($q, $v) => $q->where('statut', $v));

        return view('mobilisations.index', [
            'total' => Argent::str((string) ((clone $requete)->where('statut', 'valide')->sum('montant') ?: '0')),
            'mobilisations' => $requete->with(['source', 'ptba', 'exercice'])->latest('date_mobilisation')->paginate(25)->withQueryString(),
            'exerciceId' => $exercice, 'exercices' => M\Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'sources' => M\SourceFinancement::orderBy('code')->pluck('code', 'id'),
        ]);
    }

    private function formulaire(?M\Mobilisation $mobilisation)
    {
        return view('mobilisations.form', [
            'm' => $mobilisation,
            'sources' => M\SourceFinancement::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'exercices' => M\Exercice::whereIn('statut', ['preparation', 'ouvert'])->orderByDesc('annee')->pluck('annee', 'id'),
            'ptbas' => M\Ptba::where('statut', '!=', 'archive')->orderBy('code')->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->intitule]),
            'jeton' => (string) Str::uuid(),
        ]);
    }

    public function create(Request $request)
    {
        Droits::exiger($request->user(), 'mobilisations.saisir');

        return $this->formulaire(null);
    }

    private function donnees(Request $request): array
    {
        return $request->validate([
            'source_id' => ['required', Regles::existe('sources_financement')], 'ptba_id' => ['nullable', Regles::existe('ptbas')],
            'exercice_id' => ['required_without:ptba_id', 'nullable', Regles::existe('exercices_budgetaires')],
            'date_mobilisation' => ['required', 'date'], 'montant' => ['required', 'string', 'max:30'],
            'justificatif' => ['nullable', 'string', 'max:255'], 'jeton' => ['nullable', 'string', 'max:64'],
        ]);
    }

    public function store(Request $request)
    {
        $m = $this->service->creer($this->donnees($request), $request->user());

        return $this->succes('Mobilisation '.$m->reference.' enregistrée.', route('mobilisations.show', $m));
    }

    public function edit(Request $request, M\Mobilisation $mobilisation)
    {
        Droits::exiger($request->user(), 'mobilisations.saisir', $mobilisation->directionDossier());

        return $this->formulaire($mobilisation);
    }

    public function update(Request $request, M\Mobilisation $mobilisation)
    {
        $this->service->modifier($mobilisation, $this->donnees($request), $request->user());

        return $this->succes('Mobilisation modifiée.', route('mobilisations.show', $mobilisation));
    }

    public function show(Request $request, M\Mobilisation $mobilisation)
    {
        Droits::exiger($request->user(), 'financements.consulter', $mobilisation->directionDossier());

        return view('mobilisations.show', ['m' => $mobilisation->load(['source', 'ptba', 'exercice', 'saisisseur'])]);
    }
}
