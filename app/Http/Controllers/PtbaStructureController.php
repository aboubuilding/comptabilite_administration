<?php

namespace App\Http\Controllers;

use App\Enums\TypeElement;
use App\Http\Requests\ElementRequest;
use App\Models\ElementVersion;
use App\Models\Indicateur;
use App\Models\IndicateurCible;
use App\Models\LigneBudgetaire;
use App\Models\Programmation;
use App\Models\Ptba;
use App\Models\PtbaVersion;
use App\Models\RubriquePip;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\Ptba\ArbreBudgetaire;
use App\Services\Ptba\StructurePtbaService;
use App\Support\Droits;
use App\Support\Regles;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\Request;

class PtbaStructureController extends Controller
{
    public function __construct(private readonly StructurePtbaService $service) {}

    /** Le budget actualisé, seul modifiable. */
    private function courante(Ptba $ptba): PtbaVersion
    {
        return $ptba->versionCourante();
    }

    private function version(Request $request, Ptba $ptba): PtbaVersion
    {
        Droits::exiger($request->user(), 'ptba.consulter', $ptba->direction_id);

        return $request->query('version') ? PtbaVersion::where('ptba_id', $ptba->id)->findOrFail($request->query('version'))
            : $ptba->versionCourante();
    }

    private function noeud(PtbaVersion $version, int $elementId): ElementVersion
    {
        return ElementVersion::with(['element', 'responsable'])->where('ptba_version_id', $version->id)->where('ptba_element_id', $elementId)->firstOrFail();
    }

    private function listes(): array
    {
        return [
            'utilisateurs' => User::query()->deLOrganisation()->where('actif', true)->orderBy('name')->pluck('name', 'id'),
            'rubriques' => RubriquePip::where('actif', true)->orderBy('code')->pluck('libelle', 'id'),
        ];
    }

    public function nouvelElement(Request $request, Ptba $ptba)
    {
        $version = $this->version($request, $ptba);
        $parent = $request->query('parent') ? $this->noeud($version, (int) $request->query('parent')) : null;
        // Seule l'activité a un formulaire long ; les composantes se créent dans une fenêtre de l'arbre.
        if (! $parent || $parent->element->type !== TypeElement::Composante->value) {
            return redirect()->route('ptbas.show', $ptba);
        }

        return view('ptbas.element-form', compact('ptba', 'version', 'parent') + $this->listes());
    }

    private function trouver(array $branches, int $element): ?array
    {
        foreach ($branches as $b) {
            if ($b['noeud']->ptba_element_id === $element) {
                return $b;
            }
            if ($trouve = $this->trouver($b['enfants'], $element)) {
                return $trouve;
            }
        }

        return null;
    }

    public function element(Request $request, Ptba $ptba, int $element, ArbreBudgetaire $arbre, SituationRepositoryInterface $situation)
    {
        $version = $this->version($request, $ptba);
        $noeud = $this->noeud($version, $element);
        $cibles = IndicateurCible::with('indicateur')->where('ptba_version_id', $version->id)->whereHas('indicateur', fn ($q) => $q->where('ptba_element_id', $element))->get();

        // Budget de l'élément et de ses sous-éléments, puis TDR et marchés de l'activité.
        $noeuds = $version->elements()->get();
        $descendants = [$element];
        for ($i = 0; $i < count($descendants); $i++) {
            array_push($descendants, ...$noeuds->where('parent_element_id', $descendants[$i])->pluck('ptba_element_id')->all());
        }
        $credits = $version->credits()->get()->groupBy('ligne_budgetaire_id');
        $lignes = $version->couts()->with('ligne')->get()->filter(fn ($c) => in_array($c->ligne->ptba_element_id, $descendants, true))
            ->sortBy('ligne.code')->map(fn ($c) => ['cout' => $c, 'credits' => $credits->get($c->ligne_budgetaire_id) ?? collect()])->values();
        $branche = $this->trouver($arbre->construire($ptba, $version, $situation->lignes(['ptba_id' => $ptba->id]))['racines'], $element);

        return view('ptbas.element', [
            'ptba' => $ptba, 'version' => $version, 'noeud' => $noeud, 'cibles' => $cibles,
            'lignes' => $lignes, 'sources' => SourceFinancement::pluck('code', 'id'), 'executions' => $branche['executions'] ?? [],
            'executable' => $noeud->element->type === 'activite' && $ptba->statut->value === 'en_execution' && ! Tenant::lectureSeule(),
            'situationEnveloppe' => $branche['enveloppe'] ?? null,
            'programmations' => Programmation::where('ptba_version_id', $version->id)->whereIn('indicateur_id', $cibles->pluck('indicateur_id'))->get()->groupBy('indicateur_id'),
            'modifiable' => $version->modifiable() && $request->user()->peut('ptba.saisir', $ptba->direction_id),
        ] + $this->listes());
    }

    public function ajouterElement(ElementRequest $request, Ptba $ptba)
    {
        $d = $request->validated();
        $this->service->ajouterElement($this->courante($ptba), TypeElement::from($d['type']), isset($d['parent_id']) ? (int) $d['parent_id'] : null, $d, $request->user());

        return $this->succes('Élément ajouté.', route('ptbas.show', [$ptba, 'onglet' => 'plan', 'version' => $ptba->version_en_vigueur_id]));
    }

    public function modifierElement(ElementRequest $request, Ptba $ptba, int $element)
    {
        $this->service->modifierElement($this->noeud($this->courante($ptba), $element), $request->validated(), $request->user());

        return $this->succes('Élément mis à jour.');
    }

    public function retirerElement(Request $request, Ptba $ptba, int $element)
    {
        $this->service->retirerElement($this->noeud($this->courante($ptba), $element), $request->user());

        return $this->succes('Élément retiré.', route('ptbas.show', [$ptba, 'onglet' => 'plan', 'version' => $ptba->version_en_vigueur_id]));
    }

    public function budgetComposante(Request $request, Ptba $ptba, int $element)
    {
        $d = $request->validate(['budget' => ['nullable', 'string', 'max:30']]);
        $this->service->definirBudgetComposante($this->noeud($this->courante($ptba), $element), $d['budget'] ?? null, $request->user());

        return $this->succes('Budget de la composante enregistré.');
    }

    public function ligne(Request $request, Ptba $ptba, ?LigneBudgetaire $ligne = null)
    {
        $version = $this->version($request, $ptba);
        abort_if($ligne && $ligne->ptba_id !== $ptba->id, 404);
        $noeuds = $version->elements()->with('element')->get();

        return view('ptbas.ligne-form', [
            'ptba' => $ptba, 'version' => $version, 'ligne' => $ligne,
            'cout' => $ligne ? $version->couts()->where('ligne_budgetaire_id', $ligne->id)->value('cout_prevu') : null,
            'credits' => $ligne ? $version->credits()->where('ligne_budgetaire_id', $ligne->id)->pluck('montant', 'source_id') : collect(),
            'sources' => SourceFinancement::where('actif', true)->orderBy('code')->get(),
            'elements' => $noeuds->filter(fn ($n) => $n->element->type === 'activite')->sortBy('code')
                ->mapWithKeys(fn ($n) => [$n->ptba_element_id => $n->code.' — '.$n->libelle]),
            'activiteChoisie' => $request->integer('activite') ?: null,
        ]);
    }

    public function enregistrerLigne(Request $request, Ptba $ptba, ?LigneBudgetaire $ligne = null)
    {
        abort_if($ligne && $ligne->ptba_id !== $ptba->id, 404);
        $d = $request->validate([
            'code' => ['required', 'string', 'max:40'], 'libelle' => ['required', 'string', 'max:255'],
            'ptba_element_id' => ['nullable', Regles::existe('ptba_elements')],
            'cout_prevu' => ['required', 'string', 'max:30'], 'credits' => ['nullable', 'array'], 'credits.*' => ['nullable', 'string', 'max:30'],
        ]);
        $this->service->enregistrerLigne($this->courante($ptba), $d, $request->user(), $ligne);

        return $this->succes('Ligne budgétaire enregistrée.', route('ptbas.show', [$ptba, 'onglet' => 'budget', 'version' => $ptba->version_en_vigueur_id]));
    }

    public function retirerLigne(Request $request, Ptba $ptba, LigneBudgetaire $ligne)
    {
        abort_if($ligne->ptba_id !== $ptba->id, 404);
        $this->service->retirerLigne($this->courante($ptba), $ligne, $request->user());

        return $this->succes('Ligne retirée.');
    }

    public function budget(Request $request, Ptba $ptba)
    {
        $d = $request->validate(['budget_total' => ['required', 'string', 'max:30'], 'contributions' => ['nullable', 'array'], 'contributions.*' => ['nullable', 'string', 'max:30']]);
        $this->service->definirBudget($this->courante($ptba), $d['budget_total'], $d['contributions'] ?? [], $request->user());

        return $this->succes('Budget et contributions enregistrés.');
    }

    public function indicateur(Request $request, Ptba $ptba, int $element, ?Indicateur $indicateur = null)
    {
        abort_if($indicateur && $indicateur->ptba_element_id !== $element, 404);
        $d = $request->validate([
            'libelle' => ['required', 'string', 'max:255'], 'unite' => ['required', 'string', 'max:60'],
            'poids' => ['nullable', 'string', 'max:10'], 'valeur_reference' => ['nullable', 'string', 'max:30'],
            'cible' => ['required', 'string', 'max:30'], 'mois' => ['nullable', 'array'], 'mois.*' => ['nullable', 'string', 'max:30'],
        ]);
        $this->noeud($this->courante($ptba), $element);
        $this->service->enregistrerIndicateur($this->courante($ptba), $element, $d, $d['mois'] ?? [], $request->user(), $indicateur);

        return $this->succes('Résultat attendu enregistré.');
    }

    public function retirerIndicateur(Request $request, Ptba $ptba, int $element, Indicateur $indicateur)
    {
        abort_if($indicateur->ptba_element_id !== $element || $indicateur->ptba_id !== $ptba->id, 404);
        $this->service->retirerIndicateur($this->courante($ptba), $indicateur, $request->user());

        return $this->succes('Résultat attendu retiré.');
    }
}
