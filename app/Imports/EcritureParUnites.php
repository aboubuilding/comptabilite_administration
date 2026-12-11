<?php

namespace App\Imports;

use App\Enums\TypeElement;
use App\Models\Credit;
use App\Models\ElementVersion;
use App\Models\Import;
use App\Models\LigneCout;
use App\Models\PtbaVersion;
use App\Models\Tdr;
use App\Models\User;
use App\Support\Argent;
use App\Support\RegleMetier;
use Illuminate\Support\Collection;

/**
 * Écriture progressive, quand l'écriture groupée est refusée par un plafond : la structure d'abord, puis les montants
 * dans l'ordre du fichier. Les éléments sont essayés par lots, avec tous les contrôles ; un lot refusé est découpé en
 * deux jusqu'à isoler l'élément qui dépasse : lui seul est annulé et ses lignes sont listées.
 */
trait EcritureParUnites
{
    /**
     * @param  Collection<int, array>  $d  lignes valides, par identifiant de ligne d'import
     * @return array{rejets: array<int, string>, reserves: array<int, string>, avis: list<string>}
     */
    private function parUnites(Import $import, Collection $d, User $user): array
    {
        $ptba = $import->ptba()->first();
        $version = $ptba->versionCourante();
        $avant = $this->etatActuel($version);
        $rapport = $import->rapport;
        $majBudget = (bool) $rapport['maj_budget'];
        $plan = $this->plan($d, $avant, ($rapport['avec_rejets'] ?? false));
        $ids = $avant['noeuds']->map(fn ($n) => $n->ptba_element_id)->all();
        $retour = ['rejets' => [], 'reserves' => [], 'avis' => []];

        $essai = function (callable $ecriture) use ($version, $user): ?string {
            try {
                $this->structure->enBloc($version, $user, $ecriture);

                return null;
            } catch (RegleMetier $e) {
                return $e->getMessage();
            }
        };
        $noeud = function (string $code) use (&$ids, $version) {
            return ElementVersion::with(['element', 'version'])->where('ptba_version_id', $version->id)->where('ptba_element_id', $ids[$code] ?? 0)->firstOrFail();
        };
        $rejeter = function (int $id, string $motif) use (&$retour) {
            $retour['rejets'][$id] ??= $motif;
        };
        // Rejette tout ce qui dépend d'un élément qui n'a pas pu être créé.
        $rejeterSous = function (string $code, string $motif) use (&$rejeterSous, $d, $rejeter) {
            foreach ($d->where('parent', $code) as $id => $x) {
                $rejeter($id, "Rejetée : « $code » n'a pas pu être créé ($motif)");
                if (in_array($x['type'], ['composante', 'activite'], true)) {
                    $rejeterSous($x['code'], $motif);
                }
            }
        };

        /*
         * Essaie des unités en un seul lot (`$apres` : écritures communes au lot) ; refusé, le lot est découpé en deux,
         * dans l'ordre du fichier.
         */
        $lot = function (array $unites, callable $refus, ?callable $apres = null) use (&$lot, $essai, &$ids) {
            if ($unites === []) {
                return;
            }
            $copie = $ids;
            $m = $essai(function ($v) use ($unites, $apres) {
                foreach ($unites as $unite) {
                    $unite($v);
                }
                if ($apres) {
                    $apres($v, array_keys($unites));
                }
            });
            if ($m === null) {
                return;
            }
            $ids = $copie;
            if (count($unites) === 1) {
                $refus(array_key_first($unites), $m);

                return;
            }
            foreach (array_chunk($unites, (int) ceil(count($unites) / 2), true) as $moitie) {
                $lot($moitie, $refus, $apres);
            }
        };

        // 1. Retraits annoncés à la prévisualisation.
        foreach ($this->retraitsAutorises($plan, $rapport) as $r) {
            if ($m = $essai(fn ($v) => $this->structure->retirerIndicateur($v, $r, $user))) {
                $retour['avis'][] = "Résultat attendu « {$r->libelle} » conservé : $m";
            }
        }
        foreach ($this->noeudsARetirer($plan, $avant, $rapport) as $code => $n) {
            if ($m = $essai(fn () => $this->structure->retirerElement($n->fresh(['element', 'version']), $user))) {
                $retour['avis'][] = "« $code » conservé : $m";
            } else {
                unset($ids[$code]);
            }
        }

        // 2. Structure des composantes, parentes d'abord.
        $composantes = $d->where('type', 'composante');
        $ordre = [];
        while ($composantes->isNotEmpty()) {
            $cle = $composantes->search(fn ($c) => $c['parent'] === '' || isset($ids[$c['parent']]));
            if ($cle === false) {
                foreach ($composantes as $id => $c) {
                    $rejeter($id, 'Composante parente non créée.');
                    $rejeterSous($c['code'], 'composante parente non créée');
                }
                break;
            }
            $c = $composantes->pull($cle);
            $m = null;
            if ($e = $avant['noeuds']->get($c['code'])) {
                if ($e->libelle !== $c['libelle']) {
                    $m = $essai(fn () => $this->structure->modifierElement($e, ['code' => $c['code'], 'libelle' => $c['libelle'], 'ordre' => $e->ordre, 'description' => $e->description], $user));
                }
            } else {
                $m = $essai(function ($v) use ($c, &$ids, $user) {
                    $ids[$c['code']] = $this->structure->ajouterElement($v, TypeElement::Composante, $ids[$c['parent']] ?? null, ['code' => $c['code'], 'libelle' => $c['libelle']], $user)->ptba_element_id;
                });
                if ($m) {
                    unset($ids[$c['code']]);
                }
            }
            if ($m) {
                $rejeter($cle, $m);
                $rejeterSous($c['code'], $m);

                continue;
            }
            $ordre[$cle] = $c;
        }

        // 3. Budgets et répartitions écrits dans le fichier ; à défaut (ou refusés), la composante suit ses activités.
        $calculees = [];
        $parts = $d->where('type', 'part');
        foreach ($ordre as $id => $c) {
            $code = $c['code'];
            $p = $plan['composantes'][$code];
            if ($p['gele'] ?? false) {
                continue;
            }
            if ($c['budget_n'] === null && $parts->where('parent', $code)->isEmpty()) {
                $calculees[$code] = true;

                continue;
            }
            $m = $essai(function () use ($noeud, $code, $p, $user) {
                if ($p['parts'] !== []) {
                    $this->structure->definirFinancementComposante($noeud($code), $p['parts'], $user);
                } elseif (! Argent::egal((string) ($noeud($code)->budget ?? '0'), $p['budget'])) {
                    $this->structure->definirBudgetComposante($noeud($code), $p['budget'], $user);
                }
            });
            if ($m) {
                $calculees[$code] = true;
                $retour['reserves'][$id] = 'Budget de la composante non repris : '.$m;
                foreach ($parts->where('parent', $code) as $idPart => $x) {
                    $rejeter($idPart, $m);
                }
            }
        }

        // 4. Activités : la structure, sans montants.
        $unites = [];
        foreach ($d->where('type', 'activite') as $id => $a) {
            if (isset($retour['rejets'][$id])) {
                continue;
            }
            $champs = $this->champsActivite($a);
            if ($e = $avant['noeuds']->get($a['code'])) {
                $unites[$id] = $this->activiteModifiee($e, $champs)
                    ? fn () => $this->structure->modifierElement($e, $champs + ['ordre' => $e->ordre] + $e->only(['sans_cout', 'inscrit_pip', 'rubrique_pip_id']), $user)
                    : fn () => null;
            } else {
                $unites[$id] = function ($v) use ($a, $champs, &$ids, $user) {
                    $ids[$a['code']] = $this->structure->ajouterElement($v, TypeElement::Activite, $ids[$a['parent']] ?? null, $champs, $user)->ptba_element_id;
                };
            }
        }
        $lot($unites, function (int $id, string $m) use ($d, $rejeter, $rejeterSous) {
            $rejeter($id, $m);
            $rejeterSous($d[$id]['code'], $m);
        });
        $activites = $d->where('type', 'activite')->reject(fn ($a, $id) => isset($retour['rejets'][$id]));

        $parentDe = fn (string $code) => $d->whereIn('type', ['composante', 'activite'])->firstWhere('code', $code)['parent'] ?? '';
        // Relève les composantes calculées au-dessus des activités données, les plus profondes d'abord.
        $relever = function (array $codes, array $tdrEnPlus = []) use ($version, $user, &$calculees, $avant, $parentDe) {
            $profondeurs = [];
            $enPlus = [];
            foreach ($codes as $i => $activite) {
                $chaine = [];
                for ($code = $parentDe($activite); $code !== ''; $code = $parentDe($code)) {
                    $chaine[] = $code;
                }
                foreach ($chaine as $rang => $code) {
                    if (isset($calculees[$code])) {
                        $profondeurs[$code] = count($chaine) - $rang;
                        $enPlus[$code] = Argent::plus($enPlus[$code] ?? '0', $tdrEnPlus[$i] ?? '0');
                    }
                }
            }
            arsort($profondeurs);
            foreach (array_keys($profondeurs) as $code) {
                $this->releverComposante($version, (string) $code, $enPlus[$code], $avant, $user);
            }
        };
        $budgetPtba = function (PtbaVersion $v) use ($majBudget, $user) {
            if ($majBudget) {
                $contributions = Credit::where('ptba_version_id', $v->id)->get()->groupBy('source_id')->map(fn ($g) => Argent::somme($g->pluck('montant')))->all();
                $this->structure->definirBudget($v, Argent::somme(LigneCout::where('ptba_version_id', $v->id)->pluck('cout_prevu')), $contributions, $user);
            }
        };

        // 5. Budgets des activités, dans l'ordre du fichier.
        $unites = [];
        foreach ($activites as $id => $a) {
            $code = $a['code'];
            $ancien = $avant['budgets'][$code] ?? ['cout' => '0.00', 'credits' => []];
            $nouveau = $plan['budgets'][$code] ?? ['cout' => '0.00', 'credits' => []];
            if (! Argent::egal($ancien['cout'], $nouveau['cout']) || ! self::memesMontants($ancien['credits'], $nouveau['credits'])) {
                $unites[$id] = fn () => $this->structure->definirBudgetActivite($noeud($code), $nouveau['cout'], $nouveau['credits'], $user);
            }
        }
        $lot($unites, function (int $id, string $m) use ($d, $rejeter, &$retour) {
            $retour['reserves'][$id] = 'Budget de l\'activité non repris : '.$m;
            foreach ($d->where('type', 'ligne')->where('parent', $d[$id]['code']) as $idLigne => $x) {
                $rejeter($idLigne, $m);
            }
        }, function (PtbaVersion $v, array $cles) use ($d, $relever, $budgetPtba) {
            $relever(array_map(fn ($id) => $d[$id]['code'], $cles));
            $budgetPtba($v);
        });
        if ($m = $essai(fn ($v) => $budgetPtba($v))) {
            $retour['avis'][] = 'Budget total du PTBA non modifié : '.$m;
        }

        // 6. Résultats attendus, programmation financière, TDR.
        $unites = [];
        foreach ($d->where('type', 'resultat') as $id => $r) {
            if (! isset($retour['rejets'][$id])) {
                $unites[$id] = fn ($v) => $this->ecrireResultat($v, $r, $ids, $avant, $user);
            }
        }
        $lot($unites, $rejeter);
        if (self::avecProgrammation($import)) {
            $unites = [];
            foreach ($activites as $id => $a) {
                if (! self::memesMontants($avant['programmes'][$a['code']] ?? [], $a['mois_n'] ?? [])) {
                    $unites[$id] = fn () => $this->structure->programmerActivite($noeud($a['code']), $a['mois_n'] ?? [], $user);
                }
            }
            $lot($unites, function (int $id, string $m) use (&$retour) {
                $retour['reserves'][$id] = 'Programmation financière non reprise : '.$m;
            });
        }
        foreach ($d->where('type', 'tdr') as $id => $t) {
            if (isset($retour['rejets'][$id]) || isset($avant['tdrs'][$t['parent']][self::cle($t['libelle'])])) {
                continue;
            }
            $m = $essai(function () use ($ptba, $t, $ids, $user, $relever) {
                $relever([$t['parent']], [$t['budget_n']]);
                $this->creerTdr($ptba, $t, $ids, $user);
            });
            if ($m) {
                $rejeter($id, $m);
            }
        }

        return $retour;
    }

    /** Budget d'une composante sans montant propre : le plus grand de ses sous-niveaux budgétés ou de leurs TDR. */
    private function releverComposante(PtbaVersion $version, string $code, string $tdrEnPlus, array $avant, User $user): void
    {
        $etat = $this->etatActuel($version);
        $element = $etat['noeuds']->get($code);
        if (! $element) {
            return;
        }
        $cumuler = function (int $parent) use (&$cumuler, $etat): array {
            $total = '0.00';
            $tdr = '0.00';
            $sources = [];
            foreach ($etat['noeuds']->where('parent_element_id', $parent) as $enfant) {
                if ($enfant->element->type === TypeElement::Activite->value) {
                    $b = $etat['budgets'][$enfant->code] ?? ['cout' => '0.00', 'credits' => []];
                    $total = Argent::plus($total, $b['cout']);
                    $credits = $b['credits'];
                    $tdr = Argent::plus($tdr, Argent::somme(Tdr::where('activite_element_id', $enfant->ptba_element_id)->where('statut', 'actif')->pluck('montant')));
                } else {
                    [$t, $x, $credits] = $cumuler($enfant->ptba_element_id);
                    $total = Argent::plus($total, Argent::max((string) ($enfant->budget ?? '0'), Argent::max($t, $x)));
                    $tdr = Argent::plus($tdr, $x);
                }
                foreach ($credits as $source => $montant) {
                    $sources[$source] = Argent::plus($sources[$source] ?? '0', $montant);
                }
            }

            return [$total, $tdr, array_filter($sources, fn ($m) => Argent::positif($m))];
        };
        [$total, $tdr, $sources] = $cumuler($element->ptba_element_id);
        $budget = Argent::max($total, Argent::plus($tdr, $tdrEnPlus));
        $sansRepartition = $avant['noeuds']->has($code) && ($avant['parts'][$code] ?? []) === [];
        $c = $element->fresh(['element', 'version']);
        if (! $sansRepartition && $sources !== [] && Argent::egal(Argent::somme($sources), $budget)) {
            $this->structure->definirFinancementComposante($c, $sources, $user);

            return;
        }
        if (isset($etat['parts'][$code])) {
            $this->structure->definirFinancementComposante($c, [], $user);
        }
        if (! Argent::egal((string) ($c->budget ?? '0'), $budget)) {
            $this->structure->definirBudgetComposante($c->fresh(['element', 'version']), $budget, $user);
        }
    }
}
