<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeOperations;
use App\Http\Requests\DecaissementRequest;
use App\Models as M;
use App\Services\Execution\DecaissementService;
use App\Services\Execution\MandatementService;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DecaissementController extends Controller
{
    use ListeOperations;

    public function __construct(private readonly DecaissementService $service, private readonly MandatementService $mandats) {}

    public function index(Request $request)
    {
        $exercice = $this->exerciceFiltre($request);
        $requete = M\Decaissement::query()->whereHas('mandatement.engagement', fn ($q) => $this->filtrerEngagements($q, $request, 'decaissements.consulter', $exercice))
            ->when($request->query('statut'), fn ($q, $s) => $q->where('statut', $s))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('reference', 'like', "%$s%")->orWhere('beneficiaire', 'like', "%$s%")->orWhere('reference_transaction', 'like', "%$s%")));
        $total = Argent::str((string) ((clone $requete)->where('statut', 'confirme')->sum('montant') ?: '0'));

        return view('decaissements.index', [
            'paiements' => $requete->with(['mandatement.engagement.source', 'compte'])->latest('date_paiement')->latest('id')->paginate(25)->withQueryString(),
            'total' => $total, 'exerciceId' => $exercice, 'exercices' => M\Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'directions' => M\Direction::orderBy('code')->pluck('libelle', 'id'), 'sources' => M\SourceFinancement::orderBy('code')->pluck('code', 'id'),
        ]);
    }

    private function formulaire(M\Mandatement $mandat, ?M\Decaissement $paiement)
    {
        return view('decaissements.form', [
            'mandat' => $mandat, 'paiement' => $paiement, 'situation' => $this->mandats->situation($mandat),
            'comptes' => M\CompteTresorerie::where('actif', true)->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->code.' — '.$c->libelle]),
            'jeton' => (string) Str::uuid(),
        ]);
    }

    public function create(Request $request)
    {
        Droits::exiger($request->user(), 'decaissements.saisir');
        if ($id = $request->query('mandatement_id')) {
            $mandat = M\Mandatement::findOrFail($id);
            Droits::exiger($request->user(), 'decaissements.saisir', $mandat->directionDossier());
            RegleMetier::si($mandat->statut->value !== 'valide', 'Un mandat annulé ne se paie pas.');

            return $this->formulaire($mandat, null);
        }
        $directions = $request->user()->directionsPour('decaissements.saisir');
        $candidats = M\Mandatement::with('engagement')->where('statut', 'valide')
            ->when($directions !== null, fn ($q) => $q->whereHas('engagement', fn ($e) => $e->whereIn('direction_id', $directions)))->latest('id')->get()
            ->map(fn ($m) => ['m' => $m, 'reste' => $this->mandats->situation($m)['reste_a_payer']])->filter(fn ($c) => Argent::positif($c['reste']));

        return view('decaissements.choisir', compact('candidats'));
    }

    public function store(DecaissementRequest $request)
    {
        $p = $this->service->creer(M\Mandatement::findOrFail($request->validated('mandatement_id')), $request->validated(), $request->user());

        return $this->succes('Paiement '.$p->reference.' enregistré. Joignez la pièce de paiement.', route('decaissements.show', $p));
    }

    public function show(Request $request, M\Decaissement $decaissement)
    {
        $this->exigerLecture($request, $decaissement, 'decaissements.consulter');

        return view('decaissements.show', ['p' => $decaissement->load(['mandatement.engagement.source', 'mandatement.engagement.ptba', 'compte', 'saisisseur'])]);
    }

    public function edit(Request $request, M\Decaissement $decaissement)
    {
        Droits::exiger($request->user(), 'decaissements.saisir', $decaissement->directionDossier());
        RegleMetier::si(! $decaissement->statut->modifiable(), 'Un paiement annulé ne se modifie plus.');

        return $this->formulaire($decaissement->mandatement, $decaissement);
    }

    public function update(DecaissementRequest $request, M\Decaissement $decaissement)
    {
        $this->service->modifier($decaissement, $request->validated(), $request->user());

        return $this->succes('Paiement modifié.', route('decaissements.show', $decaissement));
    }
}
