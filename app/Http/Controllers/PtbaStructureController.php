<?php

namespace App\Http\Controllers;

use App\Enums\TypeElement;
use App\Http\Requests\BudgetActiviteRequest;
use App\Http\Requests\ElementRequest;
use App\Http\Requests\FinancementComposanteRequest;
use App\Http\Requests\ProgrammationFinanciereRequest;
use App\Models\ElementVersion;
use App\Models\Indicateur;
use App\Models\IndicateurCible;
use App\Models\Programmation;
use App\Models\ProgrammationFinanciere;
use App\Models\Ptba;
use App\Models\PtbaVersion;
use App\Models\RubriquePip;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\IndicateursService;
use App\Services\Ptba\ArbreBudgetaire;
use App\Services\Ptba\PlafondsParSource;
use App\Services\Ptba\StructurePtbaService;
use App\Support\Droits;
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

    public function element(Request $request, Ptba $ptba, int $element, ArbreBudgetaire $arbre, SituationRepositoryInterface $situation,
        PlafondsParSource $plafonds, IndicateursService $indicateurs)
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
        $branche = $this->trouver($arbre->construire($ptba, $version, $situation->lignes(['ptba_id' => $ptba->id]))['racines'], $element);
        $repartition = $plafonds->situation($version);
        $execution = $indicateurs->grouper($situation->lignes(['ptba_id' => $ptba->id])->whereIn('element_id', $descendants), 'source_id');

        return view('ptbas.element', [
            'ptba' => $ptba, 'version' => $version, 'noeud' => $noeud, 'cibles' => $cibles,
            'sources' => SourceFinancement::orderBy('code')->get()->keyBy('id'), 'executions' => $branche['executions'] ?? [],
            'budgetSources' => $repartition['cumul'][$element] ?? [], 'parts' => $repartition['parts'][$element] ?? null,
            'partsParent' => $repartition['parts'][$noeud->parent_element_id] ?? null, 'cumulParent' => $repartition['cumul'][$noeud->parent_element_id] ?? [],
            // Saisie : sources actives, et celles déjà utilisées par l'élément même si elles ont été désactivées depuis.
            'sourcesSaisie' => SourceFinancement::where('actif', true)->orWhereIn('id', array_keys(($repartition['cumul'][$element] ?? []) + ($repartition['parts'][$element] ?? [])))->orderBy('code')->get(),
            'cout' => $repartition['couts'][$element] ?? null, 'executionSources' => $execution,
            'programmationFinanciere' => ProgrammationFinanciere::where('ptba_version_id', $version->id)->where('ptba_element_id', $element)->pluck('montant', 'mois'),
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

    /** Formulaire de saisie sur la version courante (seule modifiable). */
    private function saisie(Request $request, Ptba $ptba, int $element, string $type): array
    {
        Droits::exiger($request->user(), 'ptba.saisir', $ptba->direction_id);
        $version = $this->courante($ptba);
        $noeud = $this->noeud($version, $element);
        abort_unless($noeud->element->type === $type, 404);

        return [$version, $noeud];
    }

    public function enregistrerBudgetActivite(BudgetActiviteRequest $request, Ptba $ptba, int $element)
    {
        $noeud = $this->noeud($this->courante($ptba), $element);
        $this->service->definirBudgetActivite($noeud, $request->validated('cout'), $request->validated('credits') ?? [], $request->user());

        return $this->succes('Budget de l\'activité '.$noeud->code.' enregistré.', route('ptbas.elements.show', [$ptba, $element]));
    }

    public function enregistrerFinancementComposante(FinancementComposanteRequest $request, Ptba $ptba, int $element)
    {
        $noeud = $this->noeud($this->courante($ptba), $element);
        $this->service->definirFinancementComposante($noeud, $request->validated('parts') ?? [], $request->user());

        return $this->succes('Répartition par source de la composante '.$noeud->code.' enregistrée.', route('ptbas.elements.show', [$ptba, $element]));
    }

    public function recalculerFinancementComposante(Request $request, Ptba $ptba, int $element)
    {
        $noeud = $this->noeud($this->courante($ptba), $element);
        $this->service->recalculerFinancementComposante($noeud, $request->user());

        return $this->succes('Répartition de la composante '.$noeud->code.' recalculée depuis ses activités.', route('ptbas.elements.show', [$ptba, $element]));
    }

    public function programmation(Request $request, Ptba $ptba, int $element, PlafondsParSource $plafonds)
    {
        [$version, $noeud] = $this->saisie($request, $ptba, $element, TypeElement::Activite->value);

        return view('ptbas.programmation-financiere', [
            'ptba' => $ptba, 'version' => $version, 'noeud' => $noeud,
            'budget' => $plafonds->situation($version)['couts'][$element] ?? '0.00',
            'mois' => ProgrammationFinanciere::where('ptba_version_id', $version->id)->where('ptba_element_id', $element)->pluck('montant', 'mois'),
        ]);
    }

    public function enregistrerProgrammation(ProgrammationFinanciereRequest $request, Ptba $ptba, int $element)
    {
        $noeud = $this->noeud($this->courante($ptba), $element);
        $this->service->programmerActivite($noeud, $request->validated('mois') ?? [], $request->user());

        return $this->succes('Programmation financière de l\'activité '.$noeud->code.' enregistrée.',
            route('ptbas.show', [$ptba, 'onglet' => 'suivi', 'version' => $ptba->version_en_vigueur_id]));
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
