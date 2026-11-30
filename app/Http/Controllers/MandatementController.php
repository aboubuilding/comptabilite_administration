<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeOperations;
use App\Http\Requests\MandatementRequest;
use App\Models as M;
use App\Services\Execution\EngagementService;
use App\Services\Execution\MandatementService;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MandatementController extends Controller
{
    use ListeOperations;

    public function __construct(private readonly MandatementService $service, private readonly EngagementService $engagements) {}

    public function index(Request $request)
    {
        $exercice = $this->exerciceFiltre($request);
        $requete = M\Mandatement::query()->whereHas('engagement', fn ($q) => $this->filtrerEngagements($q, $request, 'mandatements.consulter', $exercice))
            ->when($request->query('statut'), fn ($q, $s) => $q->where('statut', $s))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('reference', 'like', "%$s%")->orWhere('beneficiaire', 'like', "%$s%")));
        if ($request->boolean('a_payer')) {
            $ids = (clone $requete)->where('statut', 'valide')->get()->filter(fn ($m) => Argent::positif($this->service->situation($m)['reste_a_payer']))->pluck('id');
            $requete->whereIn('id', $ids);
        }
        $total = Argent::str((string) ((clone $requete)->where('statut', 'valide')->sum('montant') ?: '0'));

        return view('mandatements.index', [
            'mandats' => $requete->with(['engagement.source', 'engagement.ptba'])->latest('date_mandat')->latest('id')->paginate(25)->withQueryString(),
            'total' => $total, 'exerciceId' => $exercice, 'exercices' => M\Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'directions' => M\Direction::orderBy('code')->pluck('libelle', 'id'), 'sources' => M\SourceFinancement::orderBy('code')->pluck('code', 'id'),
        ]);
    }

    private function formulaire(Request $request, M\Engagement $engagement, ?M\Mandatement $mandat)
    {
        return view('mandatements.form', [
            'engagement' => $engagement, 'mandat' => $mandat, 'situation' => $this->engagements->situation($engagement),
            'factures' => $engagement->marche_id ? M\Facture::where('marche_id', $engagement->marche_id)->where('statut', 'enregistree')->get()
                ->mapWithKeys(fn ($f) => [$f->id => $f->numero.' — '.Argent::format($f->montant)]) : collect(),
            'jeton' => (string) Str::uuid(),
        ]);
    }

    /** Sans engagement choisi : liste des engagements ayant un reste à mandater. */
    public function create(Request $request)
    {
        Droits::exiger($request->user(), 'mandatements.saisir');
        if ($id = $request->query('engagement_id')) {
            $engagement = M\Engagement::findOrFail($id);
            Droits::exiger($request->user(), 'mandatements.saisir', $engagement->direction_id);
            RegleMetier::si($engagement->statut->value !== 'valide', 'Un engagement annulé ne se mandate pas.');

            return $this->formulaire($request, $engagement, null);
        }
        $directions = $request->user()->directionsPour('mandatements.saisir');
        $candidats = M\Engagement::where('statut', 'valide')->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->latest('id')->get()
            ->map(fn ($e) => ['e' => $e, 'reste' => $this->engagements->situation($e)['reste_a_mandater']])->filter(fn ($c) => Argent::positif($c['reste']));

        return view('mandatements.choisir', compact('candidats'));
    }

    public function store(MandatementRequest $request)
    {
        $m = $this->service->creer(M\Engagement::findOrFail($request->validated('engagement_id')), $request->validated(), $request->user());

        return $this->succes('Mandat '.$m->reference.' enregistré. Joignez la pièce du service fait.', route('mandatements.show', $m));
    }

    public function show(Request $request, M\Mandatement $mandatement)
    {
        $this->exigerLecture($request, $mandatement, 'mandatements.consulter');

        return view('mandatements.show', [
            'm' => $mandatement->load(['engagement.source', 'engagement.ptba', 'engagement.ligne', 'facture', 'attestant', 'saisisseur', 'decaissements']),
            'situation' => $this->service->situation($mandatement),
        ]);
    }

    public function edit(Request $request, M\Mandatement $mandatement)
    {
        Droits::exiger($request->user(), 'mandatements.saisir', $mandatement->directionDossier());
        RegleMetier::si(! $mandatement->statut->modifiable(), 'Un mandat annulé ne se modifie plus.');

        return $this->formulaire($request, $mandatement->engagement, $mandatement);
    }

    public function update(MandatementRequest $request, M\Mandatement $mandatement)
    {
        $this->service->modifier($mandatement, $request->validated(), $request->user());

        return $this->succes('Mandat modifié.', route('mandatements.show', $mandatement));
    }
}
