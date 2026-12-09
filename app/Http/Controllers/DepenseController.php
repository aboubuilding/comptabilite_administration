<?php

namespace App\Http\Controllers;

use App\Http\Requests\DepenseRequest;
use App\Http\Requests\EvenementRequest;
use App\Models as M;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\ControleCredits;
use App\Services\Execution\DepenseService;
use App\Support\Activites;
use App\Support\Argent;
use App\Support\Droits;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Dépenses : un seul écran qui suit les phases du circuit de chaque dépense. */
class DepenseController extends Controller
{
    public function __construct(private readonly DepenseService $service) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $exercice = $this->exerciceFiltre($request);
        $directions = $user->directionsPour('engagements.consulter');
        $requete = M\Operation::query()
            ->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))
            ->when($exercice, fn ($q, $v) => $q->where('exercice_id', $v))
            ->when($request->query('direction_id'), fn ($q, $v) => $q->where('direction_id', $v))
            ->when($request->query('ptba_id'), fn ($q, $v) => $q->where('ptba_id', $v))
            ->when($request->query('source_id'), fn ($q, $v) => $q->where('source_id', $v))
            ->when(in_array($request->query('rattachement'), ['ptba', 'hors_ptba'], true), fn ($q) => $q->where('rattachement', $request->query('rattachement')))
            ->when(in_array($request->query('pip'), ['oui', 'non'], true), fn ($q) => $q->where('inscrit_pip', $request->query('pip') === 'oui'))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('reference', 'like', "%$s%")->orWhere('objet', 'like', "%$s%")->orWhere('beneficiaire', 'like', "%$s%")))
            ->when($request->boolean('a_valider'), fn ($q) => $q->whereIn('id', M\Evenement::where('statut', 'en_attente')->select('operation_id')));

        $operations = $requete->with(['ligne', 'source', 'ptba', 'categorie'])->latest('id')->paginate(25)->withQueryString();
        $ids = $operations->pluck('id')->all();
        // Montants validés par dépense et par type de phase, et saisies en attente.
        $montants = app(CreditRepositoryInterface::class)->parOperation($ids);
        $attentes = M\Evenement::whereIn('operation_id', $ids ?: [0])->where('statut', 'en_attente')->toBase()
            ->groupBy('operation_id')->selectRaw('operation_id, COUNT(*) as n')->pluck('n', 'operation_id');

        return view('depenses.index', [
            'operations' => $operations, 'montants' => $montants, 'attentes' => $attentes, 'exerciceId' => $exercice,
            'hors' => $request->query('rattachement') === 'hors_ptba',
            'aValider' => M\Evenement::where('statut', 'en_attente')->where('saisi_par', '!=', $user->id)
                ->whereIn('operation_id', M\Operation::when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->select('id'))->count(),
            'exercices' => M\Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'directions' => M\Direction::orderBy('code')->pluck('libelle', 'id'),
            'ptbas' => M\Ptba::orderBy('code')->pluck('code', 'id'),
            'sources' => M\SourceFinancement::orderBy('code')->pluck('code', 'id'),
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user();
        $hors = $request->query('rattachement') === 'hors_ptba';
        $version = $this->service->circuitPour($hors ? 'hors_ptba' : 'ptba');
        $phase = $version->phases()->first();
        Droits::exiger($user, DepenseService::permission($phase, 'saisir'));
        $exercice = self::exerciceActif()?->id;
        $directions = $user->directionsPour(DepenseService::permission($phase, 'saisir'));
        $situation = app(SituationRepositoryInterface::class);
        $lignes = $situation->lignes(['exercice_id' => $exercice, 'rattachement' => $hors ? 'hors_ptba' : 'ptba']);
        // Venant d'un TDR ou d'une activité, seules les lignes de l'activité sont proposées.
        $tdrChoisi = $request->integer('tdr') ? M\Tdr::findOrFail($request->integer('tdr')) : null;
        $activite = $tdrChoisi?->activite_element_id ?? ($request->integer('activite') ?: null);
        if ($activite) {
            $element = M\PtbaElement::findOrFail($activite);
            $lignes = $situation->lignes(['ptba_id' => $element->ptba_id, 'element_id' => $activite]);
            $hors = false;
        }
        $sources = M\SourceFinancement::pluck('code', 'id');
        $ptbas = M\Ptba::pluck('code', 'id');
        $ouverts = M\Ptba::where('statut', 'en_execution')->pluck('id')->all();
        $controle = app(ControleCredits::class);
        $credits = $lignes->filter(fn ($l) => Argent::positif($l['credit']) && ($hors || in_array($l['ptba_id'], $ouverts, true))
                && ($directions === null || in_array($l['direction_id'], $directions, true)))
            ->mapWithKeys(fn ($l) => [$l['ligne_id'].':'.$l['source_id'] => ($l['ptba_id'] ? $ptbas[$l['ptba_id']].' · ' : '').$l['ligne_code'].' '.$l['ligne_libelle']
                .' — '.$sources[$l['source_id']].' (disponible : '.Argent::format($controle->disponible($l['ligne_id'], $l['source_id'])).')']);

        return view('depenses.create', [
            'hors' => $hors, 'credits' => $credits, 'creditChoisi' => $request->query('credit'), 'version' => $version, 'phase' => $phase,
            'fournisseurs' => M\Fournisseur::where('actif', true)->orderBy('raison_sociale')->pluck('raison_sociale', 'id'),
            'beneficiaires' => M\Beneficiaire::where('actif', true)->orderBy('nom')->pluck('nom', 'id'),
            'marches' => M\Marche::with('fournisseur')->whereIn('statut', ['attribue', 'execution'])
                ->when($activite, fn ($q) => $q->where(fn ($q) => $q->where('activite_element_id', $activite)->orWhereNull('activite_element_id')))
                ->get()->mapWithKeys(fn ($m) => [$m->id => $m->reference.' — '.Str::limit($m->objet, 50).' ('.$m->fournisseur->raison_sociale.')']),
            'tdrs' => $hors ? collect() : $this->tdrsChoisissables($activite, $directions),
            'tdrChoisi' => $tdrChoisi?->id,
            'contexte' => $activite ? (Activites::libelles([$activite])[$activite]['activite'] ?? null) : null,
            'directionsListe' => M\Direction::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'categories' => M\CategorieDepense::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'rubriques' => M\RubriquePip::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'comptes' => $this->comptes(), 'factures' => collect(), 'devises' => M\Devise::choix(),
            'jeton' => (string) Str::uuid(),
        ]);
    }

    /** TDR actifs des PTBA ouverts à la dépense, avec le montant qu'il reste à décaisser sur chacun. */
    private function tdrsChoisissables(?int $activite, ?array $directions)
    {
        $ptbas = M\Ptba::where('statut', 'en_execution')->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->select('id');
        $tdrs = M\Tdr::where('statut', 'actif')->whereIn('ptba_id', $ptbas)
            ->when($activite, fn ($q) => $q->where('activite_element_id', $activite))->orderBy('reference')->get();
        $credits = app(CreditRepositoryInterface::class);
        $activites = Activites::libelles($tdrs->pluck('activite_element_id')->all());

        return $tdrs->mapWithKeys(fn ($t) => [$t->id => $t->reference.' — '.Str::limit($t->titre, 50)
            .' ['.($activites[$t->activite_element_id]['activite']->code ?? '?').'] (reste : '.Argent::format(Argent::moins($t->montant, $credits->consommeSur('tdr_id', $t->id))).')']);
    }

    private function comptes()
    {
        return M\CompteTresorerie::where('actif', true)->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->code.' — '.$c->libelle.' ('.($c->type === 'caisse' ? 'caisse' : 'banque').')']);
    }

    public function store(DepenseRequest $request)
    {
        $d = $request->validated();
        if (blank($request->input('inscrit_pip'))) {
            unset($d['inscrit_pip']); // « Selon l'activité »
        }
        $op = $this->service->lancer($d, $request->user(), $request->fichiers());

        return $this->succes('Dépense '.$op->reference.' enregistrée.', route('depenses.show', $op));
    }

    public function show(Request $request, M\Operation $operation)
    {
        Droits::exiger($request->user(), 'engagements.consulter', $operation->direction_id);
        $operation->load(['ligne', 'source', 'ptba', 'exercice', 'direction', 'categorie', 'rubriquePip', 'fournisseur', 'marche', 'tdr', 'createur', 'circuitVersion.circuit']);
        $evenements = M\Evenement::with(['saisisseur', 'validePar', 'facture', 'compte', 'phase', 'devise'])->where('operation_id', $operation->id)->orderBy('id')->get();
        $nets = $evenements->where('nature', 'realisation')->mapWithKeys(fn ($e) => [$e->id => Argent::plus($e->montant,
            Argent::somme($evenements->where('evenement_origine_id', $e->id)->where('statut', 'valide')->pluck('montant')))]);
        $netsDevise = $evenements->where('nature', 'realisation')->mapWithKeys(fn ($e) => [$e->id => Argent::plus($e->montant_devise,
            Argent::somme($evenements->where('evenement_origine_id', $e->id)->where('statut', 'valide')->pluck('montant_devise')))]);

        return view('depenses.show', [
            'op' => $operation, 'phases' => $this->service->phases($operation), 'evenements' => $evenements, 'nets' => $nets, 'netsDevise' => $netsDevise,
            'activite' => $operation->activite?->courant(),
            'disponible' => app(ControleCredits::class)->disponible($operation->ligne_budgetaire_id, $operation->source_id),
            'comptes' => $this->comptes(), 'devises' => M\Devise::choix(),
            'factures' => $operation->marche_id ? M\Facture::where('marche_id', $operation->marche_id)->where('statut', '!=', 'annulee')->orderBy('numero')
                ->get()->mapWithKeys(fn ($f) => [$f->id => 'N° '.$f->numero.' — '.Argent::format($f->montant)]) : collect(),
            'jeton' => (string) Str::uuid(),
        ]);
    }

    public function update(Request $request, M\Operation $operation)
    {
        $d = $request->validate(['objet' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:3000'], 'beneficiaire' => ['nullable', 'string', 'max:255']]);
        $this->service->modifierInformations($operation, $d, $request->user());

        return $this->succes('Dépense modifiée.');
    }

    public function saisir(EvenementRequest $request, M\Operation $operation, M\CircuitPhase $phase)
    {
        $ev = $this->service->saisir($operation, $phase, $request->validated(), $request->user(), $request->fichiers());

        return $this->succes($phase->libelle.' : saisie enregistrée'.($ev->statut === 'en_attente' ? ', en attente de validation.' : '.'), route('depenses.show', $operation));
    }

    public function modifierSaisie(EvenementRequest $request, M\Evenement $evenement)
    {
        $this->service->modifierEnAttente($evenement, $request->validated() + $request->only('motif'), $request->user(), $request->fichiers());

        return $this->succes('Saisie modifiée.');
    }

    public function decider(Request $request, M\Evenement $evenement, string $action)
    {
        $user = $request->user();
        $message = match ($action) {
            'valider' => [$this->service->valider($evenement, $user), 'Saisie validée : elle compte désormais.'][1],
            'rejeter' => [$this->service->rejeter($evenement, $user, (string) $request->validate(['motif' => ['required', 'string', 'min:5', 'max:255']])['motif']), 'Saisie rejetée.'][1],
            'retirer' => [$this->service->retirer($evenement, $user), 'Saisie retirée : elle reste tracée, sans effet.'][1],
        };

        return $this->succes($message);
    }

    public function corriger(Request $request, M\Evenement $evenement, string $nature)
    {
        $d = $request->validate([
            'montant' => [$nature === 'rectification' ? 'required' : 'nullable', 'string', 'max:30'],
            'date_evenement' => ['required', 'date'],
            'motif' => ['required', 'string', 'min:5', 'max:255'],
            'jeton' => ['nullable', 'string', 'max:64'],
        ]);
        $ev = $this->service->corriger($evenement, $nature, $d, $request->user());

        return $this->succes(($nature === 'annulation' ? 'Annulation' : 'Rectification').' enregistrée'.($ev->statut === 'en_attente' ? ', en attente de validation.' : '.'));
    }
}
