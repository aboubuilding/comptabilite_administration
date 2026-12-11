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
use Illuminate\Support\Collection;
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
            ->when($request->query('source_id'), fn ($q, $v) => $q->whereIn('id', M\Evenement::where('source_id', $v)->select('operation_id')))
            ->when(in_array($request->query('rattachement'), ['ptba', 'hors_ptba'], true), fn ($q) => $q->where('rattachement', $request->query('rattachement')))
            ->when(in_array($request->query('pip'), ['oui', 'non'], true), fn ($q) => $q->where('inscrit_pip', $request->query('pip') === 'oui'))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('reference', 'like', "%$s%")->orWhere('objet', 'like', "%$s%")->orWhere('beneficiaire', 'like', "%$s%")))
            ->when($request->boolean('a_valider'), fn ($q) => $q->whereIn('id', M\Evenement::where('statut', 'en_attente')->select('operation_id')));

        $operations = $requete->with(['ligne', 'source', 'sourcesUtilisees', 'ptba', 'categorie'])->latest('id')->paginate(25)->withQueryString();
        $ids = $operations->pluck('id')->all();
        // Montants validés par dépense et par type de phase, et saisies en attente.
        $montants = app(CreditRepositoryInterface::class)->parOperation($ids, $request->query('source_id') ? [(int) $request->query('source_id')] : null);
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
        $directions = $user->directionsPour(DepenseService::permission($phase, 'saisir'));
        $commun = [
            'version' => $version, 'phase' => $phase,
            'fournisseurs' => M\Fournisseur::where('actif', true)->orderBy('raison_sociale')->pluck('raison_sociale', 'id'),
            'beneficiaires' => M\Beneficiaire::where('actif', true)->orderBy('nom')->pluck('nom', 'id'),
            'marches' => M\Marche::with('fournisseur')->whereIn('statut', ['attribue', 'execution'])->orderBy('reference')->get(),
            'comptes' => $this->comptes(), 'factures' => collect(), 'devises' => M\Devise::choix(),
            'jeton' => (string) Str::uuid(),
        ];

        return $hors ? $this->creerHorsPtba($request, $directions, $commun) : $this->assistant($request, $directions, $commun);
    }

    /** Dépense du PTBA, saisie étape par étape ; ?activite=, ?tdr= ou ?credit=ligne:source présélectionnent l'imputation. */
    private function assistant(Request $request, ?array $directions, array $commun)
    {
        $tdr = $request->integer('tdr') ? M\Tdr::findOrFail($request->integer('tdr')) : null;
        $activite = $tdr?->activite_element_id ?? ($request->integer('activite') ?: null);
        $ligne = preg_match('/^(\d+):\d+$/', (string) $request->query('credit'), $c) ? M\LigneBudgetaire::findOrFail($c[1]) : null;
        $voulu = $activite ? M\PtbaElement::findOrFail($activite)->ptba_id : ($ligne?->ptba_id ?? ($request->integer('ptba') ?: null));

        $ptbas = M\Ptba::where('statut', 'en_execution')->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))
            ->where(fn ($q) => $q->where('exercice_id', self::exerciceActif()?->id)->orWhere('id', $voulu))->orderBy('code')->get();
        $ptba = $ptbas->firstWhere('id', $voulu) ?? ($ptbas->count() === 1 ? $ptbas->first() : null);
        $lignes = $ptba ? $this->imputations($ptba, $activite) : collect();

        return view('depenses.assistant', $commun + [
            'ptbas' => $ptbas, 'ptba' => $ptba, 'lignes' => $lignes,
            'ligneChoisie' => $ligne?->id ?? ($activite && $lignes->count() === 1 ? $lignes->first()['id'] : null),
            'tdrs' => $this->tdrsChoisissables($activite, $directions), 'tdrChoisi' => $tdr?->id,
            'contexte' => $activite ? (Activites::libelles([$activite])[$activite]['activite'] ?? null) : null,
        ]);
    }

    /** Activités budgétées d'un PTBA, avec ce qui est affecté et disponible par source (chargées au choix du PTBA). */
    public function imputation(Request $request, M\Ptba $ptba)
    {
        $phase = $this->service->circuitPour('ptba')->phases()->first();
        Droits::exiger($request->user(), DepenseService::permission($phase, 'saisir'), $ptba->direction_id);

        return view('depenses._activites', ['lignes' => $ptba->statut->value === 'en_execution' ? $this->imputations($ptba) : collect(), 'ligneChoisie' => null]);
    }

    private function imputations(M\Ptba $ptba, ?int $activite = null): Collection
    {
        $lignes = app(SituationRepositoryInterface::class)->lignes(['ptba_id' => $ptba->id] + ($activite ? ['element_id' => $activite] : []))
            ->filter(fn ($l) => Argent::positif($l['credit']));
        $noeuds = M\ElementVersion::with('element')->where('ptba_version_id', $ptba->version_en_vigueur_id)->get()->keyBy('ptba_element_id');
        $sources = M\SourceFinancement::get()->keyBy('id');
        $controle = app(ControleCredits::class);

        return $lignes->groupBy('ligne_id')->map(function ($parts) use ($noeuds, $sources, $controle) {
            $premiere = $parts->first();
            $activite = $composante = null;
            for ($n = $noeuds->get($premiere['element_id']); $n; $n = $noeuds->get($n->parent_element_id)) {
                $activite ??= $n->element->type === 'activite' ? $n->ptba_element_id : null;
                $composante ??= $n->element->type === 'composante' ? $n->code.' — '.$n->libelle : null;
            }
            $detail = $parts->map(function ($p) use ($sources, $controle) {
                $disponible = $controle->disponible($p['ligne_id'], $p['source_id']);

                return [
                    'source_id' => $p['source_id'], 'code' => $sources[$p['source_id']]->code, 'libelle' => $sources[$p['source_id']]->libelle === $sources[$p['source_id']]->code ? '' : $sources[$p['source_id']]->libelle,
                    'affecte' => $p['credit'], 'decaisse' => $p['paye'], 'attente' => Argent::moins(Argent::moins($p['credit'], $p['paye']), $disponible),
                    'engage' => Argent::max('0', Argent::moins($p['engage'], $p['paye'])), 'disponible' => $disponible,
                ];
            })->sortBy('code')->values();

            return [
                'id' => $premiere['ligne_id'], 'code' => $premiere['ligne_code'], 'libelle' => $premiere['ligne_libelle'], 'activite' => $activite, 'composante' => $composante,
                'affecte' => Argent::somme($detail->pluck('affecte')), 'disponible' => Argent::somme($detail->pluck('disponible')), 'sources' => $detail,
            ];
        })->sortBy('code')->values();
    }

    private function creerHorsPtba(Request $request, ?array $directions, array $commun)
    {
        $lignes = app(SituationRepositoryInterface::class)->lignes(['exercice_id' => self::exerciceActif()?->id, 'rattachement' => 'hors_ptba']);
        $sources = M\SourceFinancement::pluck('code', 'id');
        $controle = app(ControleCredits::class);
        $credits = $lignes->filter(fn ($l) => Argent::positif($l['credit']) && ($directions === null || in_array($l['direction_id'], $directions, true)))
            ->mapWithKeys(fn ($l) => [$l['ligne_id'].':'.$l['source_id'] => $l['ligne_code'].' '.$l['ligne_libelle']
                .' — '.$sources[$l['source_id']].' (disponible : '.Argent::format($controle->disponible($l['ligne_id'], $l['source_id'])).')']);

        return view('depenses.create', $commun + [
            'credits' => $credits, 'creditChoisi' => $request->query('credit'),
            'directionsListe' => M\Direction::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'categories' => M\CategorieDepense::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'rubriques' => M\RubriquePip::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
        ]);
    }

    /** TDR actifs des PTBA ouverts à la dépense, avec leur activité et le montant qu'il reste à décaisser. */
    private function tdrsChoisissables(?int $activite, ?array $directions)
    {
        $ptbas = M\Ptba::where('statut', 'en_execution')->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->select('id');
        $tdrs = M\Tdr::where('statut', 'actif')->whereIn('ptba_id', $ptbas)
            ->when($activite, fn ($q) => $q->where('activite_element_id', $activite))->orderBy('reference')->get();
        $credits = app(CreditRepositoryInterface::class);
        $activites = Activites::libelles($tdrs->pluck('activite_element_id')->all());

        return $tdrs->map(fn ($t) => ['id' => $t->id, 'activite' => $t->activite_element_id, 'libelle' => $t->reference.' — '.Str::limit($t->titre, 50)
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
        $operation->load(['ligne', 'source', 'sourcesUtilisees', 'ptba', 'exercice', 'direction', 'categorie', 'rubriquePip', 'fournisseur', 'marche', 'tdr', 'createur', 'circuitVersion.circuit']);
        $evenements = M\Evenement::with(['saisisseur', 'validePar', 'facture', 'compte', 'phase', 'devise', 'source'])->where('operation_id', $operation->id)->orderBy('id')->get();
        $nets = $evenements->where('nature', 'realisation')->mapWithKeys(fn ($e) => [$e->id => Argent::plus($e->montant,
            Argent::somme($evenements->where('evenement_origine_id', $e->id)->where('statut', 'valide')->pluck('montant')))]);
        $netsDevise = $evenements->where('nature', 'realisation')->mapWithKeys(fn ($e) => [$e->id => Argent::plus($e->montant_devise,
            Argent::somme($evenements->where('evenement_origine_id', $e->id)->where('statut', 'valide')->pluck('montant_devise')))]);

        $controle = app(ControleCredits::class);
        // Ce que la dépense prend sur chaque source, phase par phase, et ce qui reste disponible sur la ligne.
        $parSource = $operation->sourcesUtilisees->sortBy('code')->values()->map(fn ($s) => [
            'source' => $s, 'phases' => $this->service->phases($operation, $s->id), 'disponible' => $controle->disponible($operation->ligne_budgetaire_id, $s->id),
        ]);
        if ($parSource->isEmpty()) {
            $parSource = collect([['source' => $operation->source, 'phases' => $this->service->phases($operation, $operation->source_id),
                'disponible' => $controle->disponible($operation->ligne_budgetaire_id, $operation->source_id)]]);
        }

        return view('depenses.show', [
            'parSource' => $parSource, 'op' => $operation, 'phases' => $this->service->phases($operation), 'evenements' => $evenements, 'nets' => $nets, 'netsDevise' => $netsDevise,
            'activite' => $operation->activite?->courant(),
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
