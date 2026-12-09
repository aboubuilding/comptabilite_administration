<?php

namespace App\Http\Controllers;

use App\Models\ElementVersion;
use App\Models\Indicateur;
use App\Models\Ptba;
use App\Models\Realisation;
use App\Services\Ptba\EcartsService;
use App\Services\Ptba\SuiviPhysiqueService;
use Illuminate\Http\Request;

/** Activités et suivi physique, tous PTBA confondus. */
class SuiviController extends Controller
{
    public function __construct(private readonly SuiviPhysiqueService $service) {}

    private function ptbas(Request $request)
    {
        $exercice = $this->exerciceFiltre($request);
        $directions = $request->user()->directionsPour('ptba.consulter');

        return Ptba::with('direction')->when($exercice, fn ($q) => $q->where('exercice_id', $exercice))
            ->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->orderBy('code')->get();
    }

    public function activites(Request $request)
    {
        $ptbas = $this->ptbas($request);
        $lignes = collect();
        foreach ($ptbas->when($request->query('ptba_id'), fn ($c, $id) => $c->where('id', (int) $id)) as $ptba) {
            if ($version = $ptba->versionCourante()) {
                $lignes = $lignes->concat($this->service->activites($version)->map(fn ($a) => $a + ['ptba' => $ptba]));
            }
        }
        if ($request->boolean('retard')) {
            $lignes = $lignes->filter(fn ($a) => $a['en_retard']);
        }

        return view('suivi.activites', ['lignes' => $lignes->values(), 'ptbas' => $ptbas->pluck('code', 'id')]);
    }

    public function index(Request $request)
    {
        $ptbas = $this->ptbas($request)->whereNotNull('version_en_vigueur_id')->values();
        $ptba = $ptbas->firstWhere('id', (int) $request->query('ptba_id')) ?? $ptbas->first();
        $activites = $ptba ? $this->service->activites($ptba->versionEnVigueur) : collect();

        return view('suivi.index', [
            'ptbas' => $ptbas->pluck('code', 'id'), 'ptba' => $ptba, 'activites' => $activites,
            'taux' => $this->service->tauxGlobal($activites),
            'peutSaisir' => $ptba && $request->user()->peut('suivi.saisir', $ptba->direction_id) && $ptba->statut->value === 'en_execution',
        ]);
    }

    /** Avancement physique comparé à l'avancement financier. */
    public function ecarts(Request $request, EcartsService $ecarts)
    {
        $ptbas = $this->ptbas($request)->whereNotNull('version_en_vigueur_id')->values();
        $ptba = $ptbas->firstWhere('id', (int) $request->query('ptba_id')) ?? $ptbas->first();

        return view('suivi.ecarts', ['ptbas' => $ptbas->pluck('code', 'id'), 'ptba' => $ptba, 'ecarts' => $ptba ? $ecarts->construire($ptba) : null]);
    }

    public function realiser(Request $request, Indicateur $indicateur)
    {
        $d = $request->validate(['quantite' => ['required', 'string', 'max:30'], 'date_effective' => ['required', 'date'], 'commentaire' => ['nullable', 'string', 'max:2000']]);
        $this->service->realiser($indicateur, $d, $request->user());

        return $this->succes('Réalisation enregistrée.');
    }

    public function annuler(Request $request, Realisation $realisation)
    {
        $d = $request->validate(['motif' => ['required', 'string', 'min:5', 'max:255']]);
        $this->service->annuler($realisation, $d['motif'], $request->user());

        return $this->succes('Réalisation annulée.');
    }

    public function statut(Request $request, ElementVersion $noeud)
    {
        $this->service->changerStatutActivite($noeud, (string) $request->input('statut_execution'), $request->user());

        return $this->succes('Statut d\'exécution mis à jour.');
    }
}
