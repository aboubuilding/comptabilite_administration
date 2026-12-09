<?php

use App\Models as M;
use App\Models\Indicateur;
use App\Services\Ptba\EcartsService;
use App\Services\Ptba\StructurePtbaService;
use App\Services\Ptba\SuiviPhysiqueService;
use App\Support\Argent;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\Monde;

/*
 * Lot 8 : suivi physique. L'avancement physique (résultats attendus) est comparé à l'avancement financier
 * (décaissé / coût prévu) par activité, composante et PTBA ; alerte au-delà de 20 points d'écart ;
 * le financier est calculé sur les montants cumulés, jamais en moyenne de taux.
 */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba(); // A1 60 M (cible 100 personnes), A2 40 M sans résultat attendu
    $this->suivi = app(SuiviPhysiqueService::class);
    $this->ecarts = app(EcartsService::class);
    $this->u = $this->m->u['compta'];
    $this->realiser = fn (Indicateur $i, string $q) => $this->suivi->realiser($i, ['quantite' => $q, 'date_effective' => $this->m->jour('04-01')], $this->u);
    $this->a1 = Indicateur::where('ptba_id', $this->ptba->id)->where('libelle', 'Personnes formées')->firstOrFail();
    $this->payerSur = fn (string $activite, string $source, string $montant) => $this->m->depensePayee($this->ptba, $montant, ['ligne_budgetaire_id' => $this->m->ligne($this->ptba, $activite)->id, 'source_id' => $this->m->sources[$source]->id]);
    $this->ligne = fn (array $e, string $code) => collect($e['lignes'])->first(fn ($l) => $l['noeud']->code === $code);
});

function activiteMesurable(Monde $m, $ptba, string $activite, string $cible)
{
    $m->activer();

    return app(StructurePtbaService::class)->enregistrerIndicateur($ptba->versionCourante(), $m->noeud($ptba, $activite)->ptba_element_id, ['libelle' => 'Résultat '.$activite, 'unite' => 'u', 'cible' => $cible], [], $m->u['compta']);
}

it('compare physique et financier par activité, composante et PTBA, sur les montants cumulés', function () {
    $a2 = activiteMesurable($this->m, $this->ptba, 'A2', '100');
    ($this->realiser)($this->a1, '50');   // A1 : 50 %
    ($this->realiser)($a2, '80');         // A2 : 80 %
    ($this->payerSur)('A1', 'ETAT', '6000000');   // A1 : 6 M / 60 M = 10 %
    ($this->payerSur)('A2', 'UE', '15000000');    // A2 : 15 M / 40 M = 37,5 %
    $e = $this->ecarts->construire($this->ptba);

    $c1 = ($this->ligne)($e, 'C1');
    expect(($this->ligne)($e, 'A1'))->toMatchArray(['physique' => '50.00', 'financier' => '10.00', 'ecart' => '-40.00', 'alerte' => 'physique_en_avance'])
        ->and(($this->ligne)($e, 'A2'))->toMatchArray(['physique' => '80.00', 'financier' => '37.50', 'ecart' => '-42.50'])
        // Physique pondéré par le coût : (50 × 60 + 80 × 40) / 100 = 62 ; financier cumulé : 21 M / 100 M = 21 %, non la moyenne 23,75.
        ->and($c1)->toMatchArray(['type' => 'composante', 'physique' => '62.00', 'financier' => '21.00', 'ecart' => '-41.00', 'cout' => '100000000.00', 'paye' => '21000000.00'])
        ->and($e['total'])->toMatchArray(['physique' => '62.00', 'financier' => '21.00', 'mesurables' => 2, 'activites' => 2]);
});

it('lève une alerte quand la dépense devance le physique, et aucune sous le seuil', function () {
    ($this->realiser)($this->a1, '10');                      // 10 %
    ($this->payerSur)('A1', 'ETAT', '25000000');             // 25 M / 60 M = 41,67 %
    $a1 = ($this->ligne)($this->ecarts->construire($this->ptba), 'A1');
    expect($a1)->toMatchArray(['financier' => '41.67', 'ecart' => '31.67', 'alerte' => 'depense_en_avance']);

    ($this->realiser)($this->a1, '30');                      // 40 % : écart 1,67 point
    expect(($this->ligne)($this->ecarts->construire($this->ptba), 'A1'))->toMatchArray(['ecart' => '1.67', 'alerte' => null]);
    // Une réalisation annulée ne compte plus.
    $r = M\Realisation::where('indicateur_id', $this->a1->id)->latest('id')->first();
    $this->suivi->annuler($r, 'Saisie erronée', $this->u);
    expect(($this->ligne)($this->ecarts->construire($this->ptba), 'A1')['alerte'])->toBe('depense_en_avance');
});

it('exclut de la comparaison les activités sans cible, mais les montre', function () {
    ($this->realiser)($this->a1, '50');
    ($this->payerSur)('A2', 'UE', '15000000');   // A2 n'a aucun résultat attendu
    $e = $this->ecarts->construire($this->ptba);
    expect(($this->ligne)($e, 'A2'))->toMatchArray(['physique' => null, 'ecart' => null, 'alerte' => null, 'mesurables' => 0, 'paye' => '15000000.00'])
        ->and($e['total'])->toMatchArray(['mesurables' => 1, 'activites' => 2, 'paye' => '0.00', 'financier' => '0.00']);
});

it('refuse les réalisations invalides et réserve la saisie à ceux qui en ont le droit', function () {
    expect(fn () => ($this->realiser)($this->a1, '0'))->toThrow(RuntimeException::class, 'positive')
        ->and(fn () => $this->suivi->realiser($this->a1, ['quantite' => '5', 'date_effective' => today()->addDay()->toDateString()], $this->u))->toThrow(RuntimeException::class, 'future')
        ->and(fn () => $this->suivi->realiser($this->a1, ['quantite' => '5', 'date_effective' => $this->m->jour('04-01')], $this->m->u['directeur']))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->suivi->annuler(($this->realiser)($this->a1, '5'), 'court', $this->m->u['directeur']))->toThrow(AuthorizationException::class);
    $r = ($this->realiser)($this->a1, '5');
    $this->suivi->annuler($r, 'Saisie erronée', $this->u);
    expect(fn () => $this->suivi->annuler($r->fresh(), 'Encore', $this->u))->toThrow(RuntimeException::class, 'déjà annulée');
});

it('affiche et exporte les écarts, et reste cloisonné par organisation', function () {
    ($this->realiser)($this->a1, '50');
    ($this->payerSur)('A1', 'ETAT', '6000000');
    $this->actingAs($this->m->u['directeur']);
    $this->get('/suivi-physique')->assertOk()->assertSee('Écarts physique et financier');
    $this->get('/suivi-physique/ecarts?ptba_id='.$this->ptba->id)->assertOk()->assertSee('Physique en avance sur la dépense')->assertSee('A1 — Activité 1')->assertSee('ecart-physique', false);
    $this->get("/etats/ecarts-physique-financier?ptba_id={$this->ptba->id}&exercice_id=tous")->assertOk()->assertSee('TOTAL');
    $this->m->activer();
    // Un PTBA d'une autre organisation n'est pas accessible.
    $autre = Monde::creer();
    $ptbaAutre = $autre->ptba('P-AUTRE');
    $this->m->activer();
    $this->actingAs($this->m->u['admin']);
    $page = $this->get('/suivi-physique/ecarts?ptba_id='.$ptbaAutre->id)->assertOk();
    $page->assertDontSee('P-AUTRE');
    $this->m->activer();
    $this->get("/etats/ecarts-physique-financier?ptba_id={$ptbaAutre->id}&exercice_id=tous")->assertNotFound();
    expect(Argent::cmp('1', '0'))->toBe(1);
});
