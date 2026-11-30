<?php

namespace App\Http\Controllers;

use App\Models as M;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\IndicateursService;
use App\Services\LigneHorsService;
use App\Support\Droits;
use App\Support\Regles;
use Illuminate\Http\Request;

class LigneHorsController extends Controller
{
    public function __construct(private readonly LigneHorsService $service) {}

    public function index(Request $request, SituationRepositoryInterface $situation, IndicateursService $indicateurs)
    {
        $exercice = $this->exerciceFiltre($request) ?? self::exerciceActif()?->id;
        $directions = $request->user()->directionsPour('hors_ptba.consulter');
        $lignes = M\LigneBudgetaire::with(['categorie', 'direction', 'exercice'])->whereNull('ptba_id')->where('exercice_id', $exercice)
            ->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->orderBy('code')->get();
        $execution = $situation->lignes(['exercice_id' => $exercice, 'rattachement' => 'hors_ptba']);

        return view('hors.index', [
            'lignes' => $lignes, 'parLigne' => $indicateurs->grouper($execution, 'ligne_id'), 'totaux' => $indicateurs->totaux($execution),
            'exerciceId' => $exercice, 'exercices' => M\Exercice::orderByDesc('annee')->pluck('annee', 'id'),
        ]);
    }

    private function listes(): array
    {
        return [
            'sources' => M\SourceFinancement::where('actif', true)->orderBy('code')->get(),
            'categories' => M\CategorieDepense::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'directions' => M\Direction::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
            'exercices' => M\Exercice::whereIn('statut', ['preparation', 'ouvert'])->orderByDesc('annee')->pluck('annee', 'id'),
        ];
    }

    private function ligne(int $id): M\LigneBudgetaire
    {
        return M\LigneBudgetaire::whereNull('ptba_id')->findOrFail($id);
    }

    public function create(Request $request)
    {
        Droits::exiger($request->user(), 'hors_ptba.gerer');

        return view('hors.form', ['ligne' => null] + $this->listes());
    }

    public function show(Request $request, int $ligne, SituationRepositoryInterface $situation, IndicateursService $indicateurs)
    {
        $l = $this->ligne($ligne)->load(['categorie', 'direction', 'exercice']);
        Droits::exiger($request->user(), 'hors_ptba.consulter', $l->direction_id);
        $execution = $situation->lignes(['rattachement' => 'hors_ptba', 'exercice_id' => $l->exercice_id])->where('ligne_id', $l->id);

        return view('hors.show', [
            'ligne' => $l, 'parSource' => $indicateurs->grouper($execution, 'source_id'), 'totaux' => $indicateurs->totaux($execution),
            'vigueur' => $l->creditsHors()->pluck('montant', 'source_id'),
        ] + $this->listes());
    }

    private function donnees(Request $request, bool $creation): array
    {
        return $request->validate([
            'exercice_id' => [$creation ? 'required' : 'nullable', Regles::existe('exercices_budgetaires')],
            'code' => ['required', 'string', 'max:40'], 'libelle' => ['required', 'string', 'max:255'],
            'categorie_depense_id' => ['required', Regles::existe('categories_depenses')], 'direction_id' => ['nullable', Regles::existe('directions')],
            'credits' => ['required', 'array'], 'credits.*' => ['nullable', 'string', 'max:30'],
        ]);
    }

    public function store(Request $request)
    {
        $l = $this->service->enregistrer($this->donnees($request, true), $request->user());

        return $this->succes('Ligne et crédits enregistrés.', route('lignes-hors.show', $l->id));
    }

    public function update(Request $request, int $ligne)
    {
        $this->service->enregistrer($this->donnees($request, false), $request->user(), $this->ligne($ligne));

        return $this->succes('Ligne et crédits mis à jour.');
    }
}
