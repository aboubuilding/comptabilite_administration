<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarcheRequest;
use App\Models as M;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Services\MarcheService;
use App\Support\Activites;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\Request;

class MarcheController extends Controller
{
    public function __construct(private readonly MarcheService $service, private readonly CreditRepositoryInterface $credits) {}

    public function index(Request $request)
    {
        $exercice = $this->exerciceFiltre($request);

        $marches = M\Marche::with(['fournisseur', 'exercice', 'avenants', 'livrables'])->when($exercice, fn ($q) => $q->where('exercice_id', $exercice))
            ->when($request->query('statut'), fn ($q, $s) => $q->where('statut', $s))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('reference', 'like', "%$s%")->orWhere('objet', 'like', "%$s%")->orWhereHas('fournisseur', fn ($f) => $f->where('raison_sociale', 'like', "%$s%"))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('marches.index', [
            'marches' => $marches, 'suivi' => $this->credits->avancement('marche_id', $marches->pluck('id')->all()),
            'exerciceId' => $exercice, 'exercices' => M\Exercice::orderByDesc('annee')->pluck('annee', 'id'),
        ]);
    }

    private function formulaire(?M\Marche $marche, ?int $activite = null)
    {
        $ptbas = M\Ptba::pluck('code', 'id');
        $element = $activite ? M\PtbaElement::findOrFail($activite) : null;

        return view('marches.form', [
            'activites' => Activites::enVigueur(),
            'activiteChoisie' => $element?->id,
            'exerciceChoisi' => $element ? M\Ptba::findOrFail($element->ptba_id)->exercice_id : self::exerciceActif()?->id,
            'marche' => $marche, 'modes' => array_combine($modes = M\Organisation::find(Tenant::exiger())->modesPassation(), $modes),
            'exercices' => M\Exercice::whereIn('statut', ['preparation', 'ouvert'])->orderByDesc('annee')->pluck('annee', 'id'),
            'fournisseurs' => M\Fournisseur::where('actif', true)->orderBy('raison_sociale')->pluck('raison_sociale', 'id'),
            'lignes' => M\LigneBudgetaire::orderBy('code')->get()->mapWithKeys(fn ($l) => [$l->id => ($l->ptba_id ? $ptbas[$l->ptba_id] : 'Hors PTBA').' · '.$l->code.' '.$l->libelle]),
        ]);
    }

    public function create(Request $request)
    {
        Droits::exiger($request->user(), 'marches.gerer');

        return $this->formulaire(null, $request->integer('activite') ?: null);
    }

    public function store(MarcheRequest $request)
    {
        $m = $this->service->enregistrer($request->validated(), $request->user());

        return $this->succes('Marché '.$m->reference.' créé.', route('marches.show', $m));
    }

    public function show(Request $request, M\Marche $marche)
    {
        $marche->load(['fournisseur', 'exercice', 'ligne', 'avenants', 'etapes', 'livrables', 'factures.mandatements']);
        $engagements = $request->user()->peut('engagements.consulter') ? $marche->engagements()->with('mandatements.decaissements')->get() : collect();
        $engage = $this->credits->engageActifMarche($marche->id);
        $paiements = $engagements->flatMap->mandatements->flatMap->decaissements;

        return view('marches.show', [
            'suivi' => $this->credits->avancement('marche_id', [$marche->id])[$marche->id],
            'rattachement' => $marche->activite_element_id ? (Activites::libelles([$marche->activite_element_id])[$marche->activite_element_id] ?? null) : null,
            'marche' => $marche, 'engagements' => $engagements, 'paiements' => $paiements,
            'plafond' => $marche->plafond(), 'engage' => $engage, 'reste' => Argent::moins($marche->plafond(), $engage),
            'facture' => Argent::somme($marche->factures->where('statut', 'enregistree')->pluck('montant')),
            'paye' => Argent::somme($paiements->filter(fn ($p) => $p->statut->value === 'confirme')->pluck('montant')),
            'gerer' => $request->user()->peut('marches.gerer') && ! in_array($marche->statut, ['solde', 'resilie', 'annule'], true) && ! Tenant::lectureSeule(),
        ]);
    }

    public function edit(Request $request, M\Marche $marche)
    {
        Droits::exiger($request->user(), 'marches.gerer');

        return $this->formulaire($marche);
    }

    public function update(MarcheRequest $request, M\Marche $marche)
    {
        $this->service->enregistrer($request->validated(), $request->user(), $marche);

        return $this->succes('Marché mis à jour.', route('marches.show', $marche));
    }

    public function action(Request $request, M\Marche $marche)
    {
        $u = $request->user();
        switch ($request->validate(['action' => ['required', 'in:statut,etape,avenant,livrable,facture']])['action']) {
            case 'statut':
                $d = $request->validate(['statut' => ['required', 'string'], 'motif' => ['nullable', 'string', 'max:255']]);
                $this->service->changerStatut($marche, $d['statut'], $d['motif'] ?? null, $u);
                break;
            case 'etape':
                $this->service->etape($marche, $request->validate(['date_etape' => ['required', 'date'], 'reference' => ['nullable', 'string', 'max:100'], 'observation' => ['nullable', 'string', 'max:2000']]), $u);
                break;
            case 'avenant':
                $d = $request->validate(['numero' => ['required', 'string', 'max:40'], 'montant' => ['required', 'string', 'max:30'], 'date_avenant' => ['required', 'date'], 'motif' => ['required', 'string', 'max:255']]);
                $this->service->avenant($marche, $d, $u);
                break;
            case 'livrable':
                $this->service->ajouterLivrable($marche, $request->validate(['intitule' => ['required', 'string', 'max:255'], 'date_prevue' => ['nullable', 'date']]), $u);
                break;
            default:
                $this->service->ajouterFacture($marche, $request->validate(['numero' => ['required', 'string', 'max:60'], 'date_facture' => ['required', 'date', 'before_or_equal:today'], 'montant' => ['required', 'string', 'max:30']]), $u);
        }

        return $this->succes('Enregistrement effectué.');
    }

    public function livrables(Request $request)
    {
        return view('marches.livrables', [
            'livrables' => M\Livrable::with('marche.fournisseur')->when($request->query('statut'), fn ($q, $s) => $q->where('statut', $s))
                ->when($request->boolean('retard'), fn ($q) => $q->where('statut', 'attendu')->whereDate('date_prevue', '<', today()))
                ->orderBy('date_prevue')->paginate(25)->withQueryString(),
        ]);
    }

    public function livrable(Request $request, M\Livrable $livrable)
    {
        $d = $request->validate(['date_remise' => ['required', 'date', 'before_or_equal:today']]);
        $this->service->remettreLivrable($livrable, $d['date_remise'], $request->user());

        return $this->succes('Remise du livrable enregistrée.');
    }

    public function factures(Request $request)
    {
        return view('marches.factures', [
            'factures' => M\Facture::with(['marche.fournisseur', 'mandatements'])->when($request->query('q'), fn ($q, $s) => $q->where('numero', 'like', "%$s%"))->latest('date_facture')->paginate(25)->withQueryString(),
        ]);
    }

    public function annulerFacture(Request $request, M\Facture $facture)
    {
        $d = $request->validate(['motif' => ['required', 'string', 'min:5', 'max:255']]);
        $this->service->annulerFacture($facture, $d['motif'], $request->user());

        return $this->succes('Facture annulée.');
    }
}
