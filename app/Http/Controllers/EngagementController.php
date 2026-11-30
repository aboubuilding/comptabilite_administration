<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeOperations;
use App\Http\Requests\EngagementRequest;
use App\Models as M;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\Execution\DegagementService;
use App\Services\Execution\EngagementService;
use App\Support\Activites;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EngagementController extends Controller
{
    use ListeOperations;

    public function __construct(private readonly EngagementService $service) {}

    public function index(Request $request)
    {
        $exercice = $this->exerciceFiltre($request);
        $requete = $this->filtrerEngagements(M\Engagement::query(), $request, 'engagements.consulter', $exercice)
            ->when($request->query('statut'), fn ($q, $s) => $q->where('statut', $s))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('reference', 'like', "%$s%")->orWhere('objet', 'like', "%$s%")->orWhere('beneficiaire', 'like', "%$s%")));
        $total = Argent::str((string) ((clone $requete)->whereIn('statut', ['valide'])->sum('montant') ?: '0'));

        return view('engagements.index', [
            'engagements' => $requete->with(['ligne', 'source', 'ptba', 'categorie', 'direction'])->latest('date_engagement')->latest('id')->paginate(25)->withQueryString(),
            'total' => $total, 'hors' => $request->query('rattachement') === 'hors_ptba', 'exerciceId' => $exercice,
            'exercices' => M\Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'directions' => M\Direction::orderBy('code')->pluck('libelle', 'id'),
            'ptbas' => M\Ptba::orderBy('code')->pluck('code', 'id'),
            'sources' => M\SourceFinancement::orderBy('code')->pluck('code', 'id'),
        ]);
    }

    private function formulaire(Request $request, ?M\Engagement $engagement)
    {
        $user = $request->user();
        $exercice = $engagement->exercice_id ?? self::exerciceActif()?->id;
        $hors = $engagement ? $engagement->rattachement === 'hors_ptba' : $request->query('rattachement') === 'hors_ptba';
        $directions = $user->directionsPour('engagements.saisir');
        // Lignes et sources disposant de crédits, avec leur disponible.
        $lignes = app(SituationRepositoryInterface::class)->lignes(['exercice_id' => $exercice, 'rattachement' => $hors ? 'hors_ptba' : 'ptba']);
        $sources = M\SourceFinancement::pluck('code', 'id');
        $ptbas = M\Ptba::pluck('code', 'id');
        // Venant d'un TDR ou d'une activité, seules les lignes de l'activité sont proposées.
        $tdrChoisi = $engagement ? $engagement->tdr : ($request->integer('tdr') ? M\Tdr::findOrFail($request->integer('tdr')) : null);
        $activite = $engagement ? null : ($tdrChoisi?->activite_element_id ?? ($request->integer('activite') ?: null));
        if ($activite) {
            $element = M\PtbaElement::findOrFail($activite);
            $ptbaActivite = M\Ptba::findOrFail($element->ptba_id);
            $exercice = $ptbaActivite->exercice_id;
            $lignes = app(SituationRepositoryInterface::class)->lignes(['ptba_id' => $ptbaActivite->id, 'element_id' => $activite]);
            $hors = false;
        }
        $ouverts = M\Ptba::where('statut', 'en_execution')->pluck('id')->all();
        $credits = $lignes->filter(fn ($l) => Argent::positif($l['credit']) && ($hors || in_array($l['ptba_id'], $ouverts, true))
                && ($hors || $directions === null || in_array($l['direction_id'], $directions, true)))
            ->mapWithKeys(fn ($l) => [$l['ligne_id'].':'.$l['source_id'] => ($l['ptba_id'] ? $ptbas[$l['ptba_id']].' · ' : '').$l['ligne_code'].' '.$l['ligne_libelle']
                .' — '.$sources[$l['source_id']].' (disponible : '.Argent::format(Argent::moins($l['credit'], $l['engage'])).')']);

        return view('engagements.form', [
            'engagement' => $engagement, 'hors' => $hors, 'credits' => $credits,
            'creditChoisi' => $engagement ? $engagement->ligne_budgetaire_id.':'.$engagement->source_id : $request->query('credit'),
            'fournisseurs' => M\Fournisseur::where('actif', true)->orderBy('raison_sociale')->pluck('raison_sociale', 'id'),
            'marches' => M\Marche::with('fournisseur')->whereIn('statut', ['attribue', 'execution'])
                ->when($activite, fn ($q) => $q->where(fn ($q) => $q->where('activite_element_id', $activite)->orWhereNull('activite_element_id')))
                ->get()->mapWithKeys(fn ($m) => [$m->id => $m->reference.' — '.Str::limit($m->objet, 50).' ('.$m->fournisseur->raison_sociale.')']),
            'tdrs' => $hors ? collect() : $this->tdrsChoisissables($activite, $directions),
            'tdrChoisi' => $tdrChoisi?->id,
            'contexte' => $activite ? (Activites::libelles([$activite])[$activite]['activite'] ?? null) : null,
            'directions' => M\Direction::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'categories' => M\CategorieDepense::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'rubriques' => M\RubriquePip::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'jeton' => (string) Str::uuid(),
        ]);
    }

    /** TDR actifs des PTBA ouverts à la dépense, avec le montant qu'il reste à engager sur chacun. */
    private function tdrsChoisissables(?int $activite, ?array $directions)
    {
        $ptbas = M\Ptba::where('statut', 'en_execution')
            ->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->select('id');
        $tdrs = M\Tdr::where('statut', 'actif')->whereIn('ptba_id', $ptbas)
            ->when($activite, fn ($q) => $q->where('activite_element_id', $activite))->orderBy('reference')->get();
        $credits = app(CreditRepositoryInterface::class);
        $suivi = $credits->avancement('tdr_id', $tdrs->pluck('id')->all());
        $activites = Activites::libelles($tdrs->pluck('activite_element_id')->all());

        return $tdrs->mapWithKeys(fn ($t) => [$t->id => $t->reference.' — '.Str::limit($t->titre, 50)
            .' ['.($activites[$t->activite_element_id]['activite']->code ?? '?').'] (reste : '.Argent::format(Argent::moins($t->montant, $suivi[$t->id]['engage'])).')']);
    }

    public function create(Request $request)
    {
        Droits::exiger($request->user(), 'engagements.saisir');

        return $this->formulaire($request, null);
    }

    public function store(EngagementRequest $request)
    {
        $d = $request->validated();
        $this->nettoyerPip($request, $d);
        $e = $this->service->creer($d, $request->user());

        return $this->succes('Engagement '.$e->reference.' enregistré. Vous pouvez joindre ses justificatifs.', route('engagements.show', $e));
    }

    /** « Hériter de l'activité » : la clé est absente, le service applique la valeur de l'activité. */
    private function nettoyerPip(Request $request, array &$d): void
    {
        if (blank($request->input('inscrit_pip'))) {
            unset($d['inscrit_pip']);
        }
    }

    public function show(Request $request, M\Engagement $engagement)
    {
        $this->exigerLecture($request, $engagement, 'engagements.consulter');

        return view('engagements.show', [
            'e' => $engagement->load(['ligne', 'source', 'ptba', 'exercice', 'direction', 'categorie', 'rubriquePip', 'fournisseur', 'marche', 'tdr', 'saisisseur', 'mandatements', 'degagements']),
            'situation' => $this->service->situation($engagement),
            'activite' => $engagement->activite?->courant(),
            'jeton' => (string) Str::uuid(),
        ]);
    }

    public function edit(Request $request, M\Engagement $engagement)
    {
        Droits::exiger($request->user(), 'engagements.saisir', $engagement->direction_id);
        RegleMetier::si(! $engagement->statut->modifiable(), 'Un engagement annulé ne se modifie plus.');

        return $this->formulaire($request, $engagement);
    }

    public function update(EngagementRequest $request, M\Engagement $engagement)
    {
        $d = $request->validated();
        $this->nettoyerPip($request, $d);
        $this->service->modifier($engagement, $d, $request->user());

        return $this->succes('Engagement modifié.', route('engagements.show', $engagement));
    }

    public function degager(Request $request, M\Engagement $engagement, DegagementService $degagements)
    {
        $d = $request->validate(['montant' => ['required', 'string', 'max:30'], 'motif' => ['required', 'string', 'min:5', 'max:255'], 'jeton' => ['nullable', 'string', 'max:64']]);
        $degagements->creer($engagement, $d, $request->user());

        return $this->succes('Dégagement enregistré.');
    }
}
