<?php

namespace App\Http\Controllers;

use App\Http\Requests\TdrRequest;
use App\Models as M;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Services\TdrService;
use App\Support\Activites;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class TdrController extends Controller
{
    public function __construct(private readonly TdrService $service, private readonly CreditRepositoryInterface $credits) {}

    public function index(Request $request)
    {
        $exercice = $this->exerciceFiltre($request);
        $directions = $request->user()->directionsPour('tdr.consulter');
        $requete = M\Tdr::query()
            ->whereIn('ptba_id', M\Ptba::query()
                ->when($exercice, fn ($q) => $q->where('exercice_id', $exercice))
                ->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->select('id'))
            ->when($request->query('ptba_id'), fn ($q, $v) => $q->where('ptba_id', $v))
            ->when($request->query('statut'), fn ($q, $v) => $q->where('statut', $v))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('reference', 'like', "%$s%")->orWhere('titre', 'like', "%$s%")));

        // Totaux de la sélection entière (et non de la seule page affichée) ; les TDR annulés sont exclus.
        $actifs = (clone $requete)->where('statut', 'actif')->get(['id', 'montant']);
        $suiviTotal = collect($this->credits->avancement('tdr_id', $actifs->pluck('id')->all()));
        $totaux = ['montant' => Argent::somme($actifs->pluck('montant'))];
        foreach (['engage', 'mandate', 'paye'] as $mesure) {
            $totaux[$mesure] = Argent::somme($suiviTotal->pluck($mesure));
        }

        $tdrs = $requete->with(['ptba', 'responsable'])->latest('id')->paginate(15)->withQueryString();

        return view('tdrs.index', [
            'tdrs' => $tdrs, 'totaux' => $totaux,
            'suivi' => $this->credits->avancement('tdr_id', $tdrs->pluck('id')->all()),
            'activites' => Activites::libelles($tdrs->pluck('activite_element_id')->all()),
            'exerciceId' => $exercice, 'exercices' => M\Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'ptbas' => M\Ptba::when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->orderBy('code')->pluck('code', 'id'),
        ]);
    }

    private function utilisateurs()
    {
        return M\User::query()->deLOrganisation()->where('actif', true)->orderBy('name')->pluck('name', 'id');
    }

    public function create(Request $request)
    {
        Droits::exiger($request->user(), 'tdr.gerer');
        $activite = $request->integer('activite') ?: null;
        if ($activite) {
            M\PtbaElement::findOrFail($activite); // l'activité d'une autre organisation est introuvable
        }
        // Venant d'une activité, la liste couvre tous les exercices ; sinon l'exercice actif.
        $activites = Activites::enVigueur($request->user()->directionsPour('tdr.gerer'), $activite ? null : self::exerciceActif()?->id);

        return view('tdrs.form', ['tdr' => null, 'activites' => $activites, 'activiteChoisie' => $activite, 'utilisateurs' => $this->utilisateurs()]);
    }

    public function store(TdrRequest $request)
    {
        $d = $request->validated();
        $element = M\PtbaElement::findOrFail($d['activite_element_id']);
        $tdr = $this->service->creer(M\Ptba::findOrFail($element->ptba_id), $element->id, $d, $request->user());

        return $this->succes('TDR '.$tdr->reference.' enregistré. Joignez le fichier du TDR si vous en disposez.', route('tdrs.show', $tdr));
    }

    private function exigerLecture(Request $request, M\Tdr $tdr): void
    {
        Droits::exiger($request->user(), 'tdr.consulter', $tdr->directionId());
    }

    private function fiche(M\Tdr $tdr): array
    {
        $tdr->load(['ptba.exercice', 'ptba.direction', 'responsable']);
        $suivi = $this->credits->avancement('tdr_id', [$tdr->id])[$tdr->id];

        return [
            'tdr' => $tdr, 'suivi' => $suivi,
            // Le plafond du TDR porte sur le décaissement (validé ou en attente).
            'reste' => Argent::moins($tdr->montant, $this->credits->consommeSur('tdr_id', $tdr->id)),
            'rattachement' => Activites::libelles([$tdr->activite_element_id])[$tdr->activite_element_id] ?? null,
        ];
    }

    public function show(Request $request, M\Tdr $tdr)
    {
        $this->exigerLecture($request, $tdr);
        $user = $request->user();
        $donnees = $this->fiche($tdr);
        $gerer = $user->peut('tdr.gerer', $tdr->directionId()) && $tdr->estActif() && ! Tenant::lectureSeule();

        return view('tdrs.show', $donnees + [
            'gerer' => $gerer,
            'depenses' => $depenses = ($user->peut('engagements.consulter', $tdr->directionId()) ? $tdr->operations()->with(['ligne', 'source'])->get() : collect()),
            'montants' => $this->credits->parOperation($depenses->pluck('id')->all()),
            'peutEngager' => $tdr->estActif() && ! Tenant::lectureSeule() && $user->peut('engagements.saisir', $tdr->directionId())
                && $tdr->ptba->statut->value === 'en_execution' && Argent::positif($donnees['reste']),
        ]);
    }

    public function pdf(Request $request, M\Tdr $tdr)
    {
        $this->exigerLecture($request, $tdr);

        return Pdf::loadView('tdrs.pdf', $this->fiche($tdr) + ['organisation' => M\Organisation::find(Tenant::exiger())])
            ->setPaper('a4')->download($tdr->reference.'.pdf');
    }

    public function edit(Request $request, M\Tdr $tdr)
    {
        Droits::exiger($request->user(), 'tdr.gerer', $tdr->directionId());
        RegleMetier::si(! $tdr->estActif(), 'Un TDR annulé ne se modifie plus.');

        return view('tdrs.form', ['tdr' => $tdr, 'activites' => [], 'activiteChoisie' => null, 'utilisateurs' => $this->utilisateurs()]);
    }

    public function update(TdrRequest $request, M\Tdr $tdr)
    {
        $this->service->modifier($tdr, $request->validated(), $request->user());

        return $this->succes('TDR mis à jour.', route('tdrs.show', $tdr));
    }

    public function annuler(Request $request, M\Tdr $tdr)
    {
        $d = $request->validate(['motif' => ['required', 'string', 'min:5', 'max:255']]);
        $this->service->annuler($tdr, $d['motif'], $request->user());

        return $this->succes('TDR annulé. Il reste consultable.');
    }
}
