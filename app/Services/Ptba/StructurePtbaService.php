<?php

namespace App\Services\Ptba;

use App\Enums\TypeElement;
use App\Models\ComposanteFinancement;
use App\Models\Credit;
use App\Models\ElementVersion;
use App\Models\Indicateur;
use App\Models\IndicateurCible;
use App\Models\LigneBudgetaire;
use App\Models\LigneCout;
use App\Models\Marche;
use App\Models\Operation;
use App\Models\Programmation;
use App\Models\ProgrammationFinanciere;
use App\Models\Ptba;
use App\Models\PtbaElement;
use App\Models\PtbaFinancement;
use App\Models\PtbaVersion;
use App\Models\SourceFinancement;
use App\Models\Tdr;
use App\Models\User;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Services\ProjetService;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Support\Facades\DB;

/**
 * Contenu d'un PTBA : composantes et activités, enveloppes, budget des activités par source, répartition des composantes
 * par source, financements, programmation financière, résultats attendus.
 * Le PTBA se saisit tant qu'il est en cours ; chaque écriture revérifie les plafonds dans la transaction.
 */
class StructurePtbaService
{
    public function __construct(private readonly CreditRepositoryInterface $credits, private readonly CoherencePtba $coherence,
        private readonly EnveloppeComposante $enveloppes, private readonly ProjetService $projets, private readonly PlafondsParSource $plafonds) {}

    public const DETAILS = ['description', 'date_debut', 'date_fin', 'responsable_id', 'sans_cout', 'inscrit_pip', 'rubrique_pip_id'];

    /** Profondeur des écritures groupées : les contrôles n'ont lieu qu'à la fin du groupe. */
    private int $differe = 0;

    /**
     * Toute écriture passe par ici. Après le traitement, on refuse (et on annule tout) si des crédits passent sous
     * le montant engagé ou si une enveloppe de composante est dépassée.
     */
    private function ecrire(PtbaVersion $version, User $user, callable $traitement): mixed
    {
        return DB::transaction(function () use ($version, $user, $traitement) {
            $ptba = Ptba::whereKey($version->ptba_id)->lockForUpdate()->firstOrFail();
            $v = PtbaVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            Droits::exiger($user, 'ptba.saisir', $ptba->direction_id);
            RegleMetier::si(! $v->modifiable(), $v->statut === 'figee' ? 'Le budget initial figé ne se modifie pas.' : 'Ce PTBA est « '.$ptba->statut->label().' » : il ne se modifie plus.');
            $resultat = $traitement($v, $ptba);
            if ($this->differe > 0) {
                return $resultat;
            }
            $v->refresh(); // une écriture groupée a pu changer le budget total
            if ($erreurs = $this->coherence->planchers($v)) {
                throw new RegleMetier($erreurs[0], $erreurs);
            }
            $this->enveloppes->exiger($v);
            $this->plafonds->exiger($v);
            // Budget en vigueur d'un PTBA rattaché : le coût total du projet n'est jamais dépassé (verrou du projet après celui du PTBA).
            if ($ptba->projet_id && $v->id === $ptba->version_en_vigueur_id) {
                $this->projets->exigerCoherence($ptba);
            }

            return $resultat;
        }, 3);
    }

    /**
     * Écritures groupées (réimport) : chaque écriture du groupe est faite sans contrôle intermédiaire, et planchers,
     * enveloppes, plafonds et coût du projet sont contrôlés une seule fois, sur le résultat final. Tout ou rien.
     */
    public function enBloc(PtbaVersion $version, User $user, callable $traitement): mixed
    {
        return $this->ecrire($version, $user, function ($v, $ptba) use ($traitement) {
            $this->differe++;
            try {
                return $traitement($v, $ptba);
            } finally {
                $this->differe--;
            }
        });
    }

    private function montantFacultatif(mixed $saisie, string $libelle): ?string
    {
        if (blank($saisie)) {
            return null;
        }
        $m = Argent::normaliser($saisie);
        RegleMetier::si($m === null || Argent::cmp($m, 0) < 0, $libelle.' doit être un montant positif.');

        return $m;
    }

    private function detailsElement(array $d, TypeElement $type): array
    {
        $champs = ['code' => trim($d['code']), 'libelle' => trim($d['libelle']), 'ordre' => (int) ($d['ordre'] ?? 0)];
        if ($type === TypeElement::Composante) {
            return $champs + ['description' => $d['description'] ?? null];
        }
        foreach (self::DETAILS as $c) {
            $champs[$c] = ($d[$c] ?? null) === '' ? null : ($d[$c] ?? null);
        }
        $champs['sans_cout'] = (bool) ($d['sans_cout'] ?? false);
        $champs['inscrit_pip'] = (bool) ($d['inscrit_pip'] ?? false);
        if ($champs['date_debut'] && $champs['date_fin']) {
            RegleMetier::si($champs['date_fin'] < $champs['date_debut'], 'La fin de l\'activité précède son début.');
        }

        return $champs;
    }

    public function ajouterElement(PtbaVersion $version, TypeElement $type, ?int $parentId, array $d, User $user): ElementVersion
    {
        return $this->ecrire($version, $user, function ($v, $ptba) use ($type, $parentId, $d) {
            $parent = $parentId ? ElementVersion::with('element')->where('ptba_version_id', $v->id)->where('ptba_element_id', $parentId)->firstOrFail() : null;
            RegleMetier::si(! in_array($type, TypeElement::sous($parent?->element->type), true),
                $type === TypeElement::Activite ? 'Une activité se place dans une composante.' : 'Une composante se place sous le PTBA ou dans une autre composante.');
            RegleMetier::si(ElementVersion::where('ptba_version_id', $v->id)->where('code', trim($d['code']))->exists(), 'Le code « '.$d['code'].' » est déjà utilisé dans ce PTBA.');
            $element = PtbaElement::create(['ptba_id' => $ptba->id, 'type' => $type->value]);

            return ElementVersion::create($this->detailsElement($d, $type) + [
                'ptba_version_id' => $v->id, 'ptba_element_id' => $element->id, 'parent_element_id' => $parentId,
                'budget' => $type === TypeElement::Composante ? $this->montantFacultatif($d['budget'] ?? null, 'Le budget de la composante') : null,
                // Une activité ajoutée après le gel du budget initial est une activité non planifiée.
                'non_planifiee' => $type === TypeElement::Activite && $ptba->budgetInitial() !== null,
            ]);
        });
    }

    /** Enveloppe d'une composante : plafond de ses sous-composantes et activités, puis de leurs TDR et marchés. */
    public function definirBudgetComposante(ElementVersion $noeud, mixed $budget, User $user): void
    {
        $montant = $this->montantFacultatif($budget, 'Le budget de la composante');
        $this->ecrire($noeud->version, $user, function () use ($noeud, $montant) {
            RegleMetier::si($noeud->element->type !== TypeElement::Composante->value, 'Seule une composante porte une enveloppe.');
            ElementVersion::findOrFail($noeud->id)->update(['budget' => $montant]);
        });
    }

    public function modifierElement(ElementVersion $noeud, array $d, User $user): void
    {
        $this->ecrire($noeud->version, $user, function ($v) use ($noeud, $d) {
            RegleMetier::si(ElementVersion::where('ptba_version_id', $v->id)->where('code', trim($d['code']))->where('id', '!=', $noeud->id)->exists(), 'Le code « '.$d['code'].' » est déjà utilisé.');
            $noeud->update($this->detailsElement($d, TypeElement::from($noeud->element->type)));
            // La ligne budgétaire de l'activité porte son code et son libellé.
            LigneBudgetaire::where('ptba_element_id', $noeud->ptba_element_id)->get()
                ->each(fn ($l) => $l->update(['code' => $noeud->code, 'libelle' => $noeud->libelle]));
        });
    }

    public function retirerElement(ElementVersion $noeud, User $user): void
    {
        $this->ecrire($noeud->version, $user, function ($v) use ($noeud) {
            $id = $noeud->ptba_element_id;
            RegleMetier::si(ElementVersion::where('ptba_version_id', $v->id)->where('parent_element_id', $id)->exists(), 'Retirez d\'abord les éléments qu\'il contient.');
            RegleMetier::si(Tdr::where('activite_element_id', $id)->where('statut', 'actif')->exists()
                || Marche::where('activite_element_id', $id)->whereNotIn('statut', ['annule', 'resilie'])->exists(), 'Des TDR ou des marchés s\'appuient sur cette activité.');
            RegleMetier::si(Operation::where('activite_element_id', $id)->exists(), 'Des dépenses sont rattachées à cette activité : elle ne peut pas être retirée.');
            $indicateurs = Indicateur::where('ptba_element_id', $id)->pluck('id');
            Programmation::where('ptba_version_id', $v->id)->whereIn('indicateur_id', $indicateurs)->delete();
            IndicateurCible::where('ptba_version_id', $v->id)->whereIn('indicateur_id', $indicateurs)->delete();
            $lignes = LigneBudgetaire::where('ptba_element_id', $id)->pluck('id');
            Credit::where('ptba_version_id', $v->id)->whereIn('ligne_budgetaire_id', $lignes)->get()->each->delete();
            LigneCout::where('ptba_version_id', $v->id)->whereIn('ligne_budgetaire_id', $lignes)->get()->each->delete();
            ComposanteFinancement::where('ptba_version_id', $v->id)->where('ptba_element_id', $id)->get()->each->delete();
            ProgrammationFinanciere::where('ptba_version_id', $v->id)->where('ptba_element_id', $id)->get()->each->delete();
            $noeud->delete();
        });
    }

    /** @return array<int, string> montants strictement positifs par source (les saisies vides ou nulles sont ignorées) */
    private function parSource(array $saisies, string $libelle): array
    {
        $retenus = [];
        foreach ($saisies as $sourceId => $montant) {
            if (blank($montant)) {
                continue;
            }
            $m = Argent::normaliser($montant);
            RegleMetier::si($m === null || Argent::cmp($m, 0) < 0, $libelle.' : montant invalide.');
            if (Argent::positif($m)) {
                SourceFinancement::findOrFail($sourceId);
                $retenus[(int) $sourceId] = $m;
            }
        }

        return $retenus;
    }

    private function activite(PtbaVersion $v, int $elementId): ElementVersion
    {
        $noeud = ElementVersion::with('element')->where('ptba_version_id', $v->id)->where('ptba_element_id', $elementId)->firstOrFail();
        RegleMetier::si($noeud->element->type !== TypeElement::Activite->value, 'Le budget se saisit au niveau d\'une activité.');

        return $noeud;
    }

    private function composante(PtbaVersion $v, int $elementId): ElementVersion
    {
        $noeud = ElementVersion::with('element')->where('ptba_version_id', $v->id)->where('ptba_element_id', $elementId)->firstOrFail();
        RegleMetier::si($noeud->element->type !== TypeElement::Composante->value, 'Seule une composante se répartit par source.');

        return $noeud;
    }

    /**
     * Budget d'une activité : son coût et ses crédits par source. L'activité a une seule ligne budgétaire, tenue par le
     * système (code et libellé de l'activité) ; elle sert de point d'appui à l'exécution. Un coût vide est la somme des
     * crédits ; un budget nul et sans crédit retire le budget de la version.
     *
     * @param  array<int, mixed>  $credits  montant par source
     */
    public function definirBudgetActivite(ElementVersion $activite, mixed $cout, array $credits, User $user): ?LigneBudgetaire
    {
        return $this->ecrire($activite->version, $user, function ($v, $ptba) use ($activite, $cout, $credits) {
            $noeud = $this->activite($v, $activite->ptba_element_id);
            $retenus = $this->parSource($credits, 'Crédit');
            $total = Argent::somme($retenus);
            $budget = blank($cout) ? $total : Argent::normaliser($cout);
            RegleMetier::si($budget === null || Argent::cmp($budget, 0) < 0, 'Le budget de l\'activité doit être un montant positif.');
            RegleMetier::si(Argent::superieur($total, $budget), 'Les financements ('.Argent::format($total).') dépassent le budget de l\'activité ('.Argent::format($budget).').');
            $ligne = LigneBudgetaire::where('ptba_element_id', $noeud->ptba_element_id)->first();
            if (! Argent::positif($budget)) {
                if ($ligne) {
                    Credit::where('ptba_version_id', $v->id)->where('ligne_budgetaire_id', $ligne->id)->get()->each->delete();
                    LigneCout::where('ptba_version_id', $v->id)->where('ligne_budgetaire_id', $ligne->id)->get()->each->delete();
                }

                return $ligne;
            }
            $ligne ??= LigneBudgetaire::create([
                'ptba_id' => $ptba->id, 'exercice_id' => $ptba->exercice_id, 'ptba_element_id' => $noeud->ptba_element_id,
                'code' => $noeud->code, 'libelle' => $noeud->libelle, 'statut' => 'active',
            ]);
            LigneCout::firstOrNew(['ptba_version_id' => $v->id, 'ligne_budgetaire_id' => $ligne->id])->fill(['cout_prevu' => $budget])->save();
            Credit::where('ptba_version_id', $v->id)->where('ligne_budgetaire_id', $ligne->id)->whereNotIn('source_id', array_keys($retenus))->get()->each->delete();
            foreach ($retenus as $sourceId => $montant) {
                Credit::firstOrNew(['ptba_version_id' => $v->id, 'ligne_budgetaire_id' => $ligne->id, 'source_id' => $sourceId])->fill(['montant' => $montant])->save();
                $this->credits->position($ligne->id, $sourceId);
            }

            return $ligne;
        });
    }

    /**
     * Répartition du budget d'une composante par source : son budget en devient la somme, et ses activités et
     * sous-composantes ne dépassent pas, source par source, leur part. Une répartition vide la supprime.
     *
     * @param  array<int, mixed>  $parts  montant par source
     */
    public function definirFinancementComposante(ElementVersion $composante, array $parts, User $user): void
    {
        $this->ecrire($composante->version, $user, function ($v) use ($composante, $parts) {
            $this->ecrireParts($v, $this->composante($v, $composante->ptba_element_id), $this->parSource($parts, 'Part'));
        });
    }

    /** Répartition recalculée : cumul, source par source, des activités et sous-composantes de la composante. */
    public function recalculerFinancementComposante(ElementVersion $composante, User $user): void
    {
        $this->ecrire($composante->version, $user, function ($v) use ($composante) {
            $noeud = $this->composante($v, $composante->ptba_element_id);
            $this->ecrireParts($v, $noeud, $this->plafonds->cumul($v, $noeud->ptba_element_id));
        });
    }

    private function ecrireParts(PtbaVersion $v, ElementVersion $noeud, array $parts): void
    {
        ComposanteFinancement::where('ptba_version_id', $v->id)->where('ptba_element_id', $noeud->ptba_element_id)
            ->whereNotIn('source_id', array_keys($parts))->get()->each->delete();
        foreach ($parts as $sourceId => $montant) {
            ComposanteFinancement::firstOrNew(['ptba_version_id' => $v->id, 'ptba_element_id' => $noeud->ptba_element_id, 'source_id' => $sourceId])
                ->fill(['montant' => $montant])->save();
        }
        if ($parts) {
            ElementVersion::findOrFail($noeud->id)->update(['budget' => Argent::somme($parts)]);
        }
    }

    /**
     * Programmation financière mensuelle d'une activité, indicative : la somme des mois ne dépasse pas son budget.
     *
     * @param  array<int, mixed>  $mois  montant par mois (1 à 12) ; vide ou nul : rien de programmé ce mois-là
     */
    public function programmerActivite(ElementVersion $activite, array $mois, User $user): void
    {
        $this->ecrire($activite->version, $user, function ($v) use ($activite, $mois) {
            $noeud = $this->activite($v, $activite->ptba_element_id);
            $montants = [];
            foreach ($mois as $m => $saisie) {
                if (blank($saisie)) {
                    continue;
                }
                $x = Argent::normaliser($saisie);
                RegleMetier::si($x === null || Argent::cmp($x, 0) < 0 || (int) $m < 1 || (int) $m > 12, 'Programmation : montant ou mois invalide.');
                if (Argent::positif($x)) {
                    $montants[(int) $m] = $x;
                }
            }
            ProgrammationFinanciere::where('ptba_version_id', $v->id)->where('ptba_element_id', $noeud->ptba_element_id)
                ->whereNotIn('mois', array_keys($montants))->get()->each->delete();
            foreach ($montants as $m => $x) {
                ProgrammationFinanciere::firstOrNew(['ptba_version_id' => $v->id, 'ptba_element_id' => $noeud->ptba_element_id, 'mois' => $m])
                    ->fill(['montant' => $x])->save();
            }
        });
    }

    /** Budget total et contributions annoncées par source. */
    public function definirBudget(PtbaVersion $version, mixed $budgetTotal, array $contributions, User $user): void
    {
        $this->ecrire($version, $user, function ($v) use ($budgetTotal, $contributions) {
            $total = Argent::normaliser($budgetTotal);
            RegleMetier::si($total === null || Argent::cmp($total, 0) < 0, 'Le budget total doit être un montant positif.');
            $v->update(['budget_total' => $total]);
            $retenues = [];
            foreach ($contributions as $sourceId => $montant) {
                if (blank($montant)) {
                    continue;
                }
                $m = Argent::normaliser($montant);
                RegleMetier::si($m === null || Argent::cmp($m, 0) < 0, 'Contribution invalide.');
                if (Argent::positif($m)) {
                    SourceFinancement::findOrFail($sourceId);
                    $retenues[(int) $sourceId] = $m;
                }
            }
            PtbaFinancement::where('ptba_version_id', $v->id)->whereNotIn('source_id', array_keys($retenues))->get()->each->delete();
            foreach ($retenues as $sourceId => $m) {
                PtbaFinancement::firstOrNew(['ptba_version_id' => $v->id, 'source_id' => $sourceId])->fill(['montant' => $m])->save();
            }
        });
    }

    /** @param array<int, mixed> $mois quantités programmées par mois (1 à 12) */
    public function enregistrerIndicateur(PtbaVersion $version, int $elementId, array $d, array $mois, User $user, ?Indicateur $indicateur = null): Indicateur
    {
        return $this->ecrire($version, $user, function ($v, $ptba) use ($elementId, $d, $mois, $indicateur) {
            ElementVersion::where('ptba_version_id', $v->id)->where('ptba_element_id', $elementId)->firstOrFail();
            $cible = Argent::normaliser($d['cible']);
            RegleMetier::si($cible === null || ! Argent::positif($cible), 'La cible doit être strictement positive.');
            $poids = Argent::normaliser($d['poids'] ?? '1') ?? '1';
            $champs = ['libelle' => $d['libelle'], 'unite' => $d['unite'], 'poids' => Argent::positif($poids) ? $poids : '1'];
            if ($indicateur) {
                RegleMetier::si($indicateur->ptba_id !== $ptba->id, 'Indicateur étranger à ce PTBA.');
                $indicateur->update($champs);
            } else {
                $indicateur = Indicateur::create($champs + ['ptba_id' => $ptba->id, 'ptba_element_id' => $elementId]);
            }
            IndicateurCible::firstOrNew(['ptba_version_id' => $v->id, 'indicateur_id' => $indicateur->id])
                ->fill(['cible' => $cible, 'valeur_reference' => Argent::normaliser($d['valeur_reference'] ?? '0') ?? '0'])->save();
            Programmation::where('ptba_version_id', $v->id)->where('indicateur_id', $indicateur->id)->delete();
            foreach ($mois as $m => $q) {
                $q = blank($q) ? null : Argent::normaliser($q);
                if ($q !== null && Argent::positif($q) && $m >= 1 && $m <= 12) {
                    Programmation::create(['ptba_version_id' => $v->id, 'indicateur_id' => $indicateur->id, 'mois' => $m, 'quantite' => $q]);
                }
            }

            return $indicateur;
        });
    }

    /** Retire un résultat attendu du budget actualisé ; impossible dès qu'une réalisation le constate. */
    public function retirerIndicateur(PtbaVersion $version, Indicateur $indicateur, User $user): void
    {
        $this->ecrire($version, $user, function ($v, $ptba) use ($indicateur) {
            RegleMetier::si($indicateur->ptba_id !== $ptba->id, 'Résultat attendu étranger à ce PTBA.');
            RegleMetier::si($indicateur->realisations()->whereNull('annule_le')->exists(),
                'Des réalisations sont saisies sur ce résultat attendu : annulez-les d\'abord.');
            Programmation::where('ptba_version_id', $v->id)->where('indicateur_id', $indicateur->id)->delete();
            IndicateurCible::where('ptba_version_id', $v->id)->where('indicateur_id', $indicateur->id)->get()->each->delete();
        });
    }

    /** Copie le contenu d'une version vers une autre version du même PTBA (identités conservées). */
    public function copier(PtbaVersion $source, PtbaVersion $cible): void
    {
        foreach ([ElementVersion::class, LigneCout::class, Credit::class, PtbaFinancement::class, ComposanteFinancement::class, ProgrammationFinanciere::class,
            IndicateurCible::class, Programmation::class] as $classe) {
            $classe::where('ptba_version_id', $source->id)->get()->each(function ($m) use ($cible) {
                $copie = $m->replicate(['version_cle']);
                $copie->ptba_version_id = $cible->id;
                $copie->save();
            });
        }
    }

    /** Duplication vers un nouveau PTBA : nouvelles identités, dates décalées, aucune exécution reprise. */
    public function dupliquer(PtbaVersion $source, PtbaVersion $cible, int $decalageAnnees): void
    {
        $ptba = $cible->ptba()->first();
        $elements = [];
        // Les parents sont recopiés avant leurs enfants (les composantes peuvent s'emboîter).
        $restants = ElementVersion::with('element')->where('ptba_version_id', $source->id)->get();
        $noeuds = collect();
        $places = [];
        while ($restants->isNotEmpty()) {
            [$prets, $restants] = $restants->partition(fn ($n) => $n->parent_element_id === null || isset($places[$n->parent_element_id]));
            if ($prets->isEmpty()) {
                [$prets, $restants] = [$restants, collect()];
            }
            foreach ($prets as $n) {
                $places[$n->ptba_element_id] = true;
                $noeuds->push($n);
            }
        }
        foreach ($noeuds as $n) {
            $element = PtbaElement::create(['ptba_id' => $ptba->id, 'type' => $n->element->type]);
            $elements[$n->ptba_element_id] = $element->id;
            $copie = $n->replicate();
            $copie->fill([
                'ptba_version_id' => $cible->id, 'ptba_element_id' => $element->id,
                'parent_element_id' => $n->parent_element_id ? ($elements[$n->parent_element_id] ?? null) : null,
                'date_debut' => $n->date_debut?->copy()->addYears($decalageAnnees),
                'date_fin' => $n->date_fin?->copy()->addYears($decalageAnnees),
                'statut_execution' => 'non_demarree', 'non_planifiee' => false,
            ])->save();
        }
        $lignes = [];
        foreach (LigneCout::with('ligne')->where('ptba_version_id', $source->id)->get() as $c) {
            $l = LigneBudgetaire::create([
                'ptba_id' => $ptba->id, 'exercice_id' => $ptba->exercice_id, 'code' => $c->ligne->code, 'libelle' => $c->ligne->libelle,
                'ptba_element_id' => $c->ligne->ptba_element_id ? ($elements[$c->ligne->ptba_element_id] ?? null) : null, 'statut' => 'active',
            ]);
            $lignes[$c->ligne_budgetaire_id] = $l->id;
            LigneCout::create(['ptba_version_id' => $cible->id, 'ligne_budgetaire_id' => $l->id, 'cout_prevu' => $c->cout_prevu]);
        }
        foreach (Credit::where('ptba_version_id', $source->id)->get() as $c) {
            Credit::create(['ptba_version_id' => $cible->id, 'ligne_budgetaire_id' => $lignes[$c->ligne_budgetaire_id], 'source_id' => $c->source_id, 'montant' => $c->montant]);
            $this->credits->position($lignes[$c->ligne_budgetaire_id], $c->source_id);
        }
        foreach (PtbaFinancement::where('ptba_version_id', $source->id)->get() as $f) {
            PtbaFinancement::create(['ptba_version_id' => $cible->id, 'source_id' => $f->source_id, 'montant' => $f->montant]);
        }
        foreach (ComposanteFinancement::where('ptba_version_id', $source->id)->get() as $p) {
            ComposanteFinancement::create(['ptba_version_id' => $cible->id, 'ptba_element_id' => $elements[$p->ptba_element_id], 'source_id' => $p->source_id, 'montant' => $p->montant]);
        }
        foreach (ProgrammationFinanciere::where('ptba_version_id', $source->id)->get() as $p) {
            ProgrammationFinanciere::create(['ptba_version_id' => $cible->id, 'ptba_element_id' => $elements[$p->ptba_element_id], 'mois' => $p->mois, 'montant' => $p->montant]);
        }
        foreach (IndicateurCible::with('indicateur')->where('ptba_version_id', $source->id)->get() as $c) {
            $i = $c->indicateur;
            $nouveau = Indicateur::create(['ptba_id' => $ptba->id, 'ptba_element_id' => $elements[$i->ptba_element_id], 'libelle' => $i->libelle, 'unite' => $i->unite, 'poids' => $i->poids]);
            IndicateurCible::create(['ptba_version_id' => $cible->id, 'indicateur_id' => $nouveau->id, 'cible' => $c->cible, 'valeur_reference' => $c->valeur_reference]);
            foreach (Programmation::where('ptba_version_id', $source->id)->where('indicateur_id', $i->id)->get() as $p) {
                Programmation::create(['ptba_version_id' => $cible->id, 'indicateur_id' => $nouveau->id, 'mois' => $p->mois, 'quantite' => $p->quantite]);
            }
        }
    }
}
