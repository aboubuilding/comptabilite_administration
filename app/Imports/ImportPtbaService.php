<?php

namespace App\Imports;

use App\Enums\TypeElement;
use App\Models\ComposanteFinancement;
use App\Models\ElementVersion;
use App\Models\Import;
use App\Models\ImportLigne;
use App\Models\LigneCout;
use App\Models\Ptba;
use App\Models\PtbaVersion;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Services\Ptba\StructurePtbaService;
use App\Services\TdrService;
use App\Support\Argent;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Import d'un PTBA. Deux formats sont reconnus :
 * - détaillé (colonne « Niveau ») : composantes, activités, résultats attendus, lignes, TDR ; c'est le format de l'export ;
 * - ministère (modèle « ptba.xlsx ») : traduit en format détaillé par FormatMinistere.
 * Les lignes budgétaires du fichier se cumulent par activité et par source : c'est le budget de l'activité (lot 3).
 * Une composante sans budget saisi reçoit le cumul de ses activités, réparti par source.
 * Rien n'est écrit avant « Importer », et l'import est tout ou rien.
 */
class ImportPtbaService
{
    public const MAX_LIGNES = 2000;

    /** colonne => intitulé dans le fichier */
    public const COLONNES = [
        'niveau' => 'Niveau', 'code' => 'Code', 'parent' => 'Code parent', 'libelle' => 'Intitulé', 'budget' => 'Budget (FCFA)',
        'source' => 'Source', 'montant' => 'Montant financé (FCFA)', 'unite' => 'Unité', 'cible' => 'Cible',
        'responsable' => 'Courriel du responsable', 'debut' => 'Début', 'fin' => 'Fin', 'description' => 'Description',
    ];

    /** Anomalie relevée à la lecture d'un classeur au format ministère, reportée sur sa ligne. */
    private const ANOMALIE = 'anomalie';

    /** type interne => libellé de la colonne « Niveau » */
    public const NIVEAUX = [
        'composante' => 'Composante', 'activite' => 'Activité', 'resultat' => 'Résultat attendu',
        'ligne' => 'Ligne budgétaire', 'tdr' => 'TDR', 'marche' => 'Marché',
    ];

    public function __construct(private readonly StructurePtbaService $structure, private readonly TdrService $tdrs, private readonly ModelePtbaExcel $classeur, private readonly FormatMinistere $ministere) {}

    private function exigerCible(Ptba $ptba, User $user): PtbaVersion
    {
        Droits::exiger($user, 'ptba.saisir', $ptba->direction_id);
        $version = $ptba->versionCourante();
        RegleMetier::si(! $version->modifiable(), 'L\'import vise un PTBA en cours.');

        return $version;
    }

    public function modele(string $format = FormatMinistere::FORMAT): string
    {
        return $format === FormatMinistere::FORMAT ? $this->classeur->modeleMinistere() : $this->classeur->modele();
    }

    /**
     * Valeur d'une cellule en texte. Une formule donne la valeur calculée enregistrée par Excel. Un fichier écrit
     * sans calcul n'enregistre aucune valeur, que le lecteur rend comme 0 : une formule qui vaut 0 reste donc
     * écrite telle quelle, pour qu'un montant inconnu soit signalé et jamais compté pour zéro.
     */
    private static function valeur(Cell $cellule): string
    {
        $v = $cellule->getValue();
        if ($cellule instanceof Cell\FormulaCell) {
            $calcule = $cellule->getComputedValue();
            $v = $calcule === null || $calcule === '' || (is_numeric($calcule) && (float) $calcule === 0.0) ? $v : $calcule;
        }

        return match (true) {
            $v instanceof \DateTimeInterface => $v->format('d/m/Y'),
            is_float($v) => Argent::normaliser($v) ?? (string) $v,
            is_string($v) => trim($v),
            is_scalar($v) => (string) $v,
            default => '',
        };
    }

    /** @return array<int, list<string>> lignes de la première feuille, par numéro de ligne Excel */
    private function lire(string $chemin): array
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true; // les numéros de ligne affichés sont ceux d'Excel
        $reader = new Reader($options);
        $lignes = [];
        try {
            $reader->open(Storage::disk('local')->path($chemin));
            foreach ($reader->getSheetIterator() as $feuille) {
                $remplies = 0;
                $vides = 0;
                foreach ($feuille->getRowIterator() as $numero => $row) {
                    $valeurs = array_map(self::valeur(...), $row->getCells());
                    if (implode('', $valeurs) === '') {
                        if (++$vides > 1000) {
                            break; // lignes vides mises en forme en fin de feuille
                        }

                        continue;
                    }
                    $vides = 0;
                    $lignes[$numero] = $valeurs;
                    RegleMetier::si(++$remplies > self::MAX_LIGNES + 1, 'Le fichier dépasse '.self::MAX_LIGNES.' lignes.');
                }
                break;
            }
            $reader->close();
        } catch (RegleMetier $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new RegleMetier('Fichier Excel illisible : utilisez un classeur .xlsx.');
        }

        return $lignes;
    }

    public static function cle(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($s)));
    }

    public function televerser(Ptba $ptba, UploadedFile $fichier, User $user, bool $majBudget = true): Import
    {
        $this->exigerCible($ptba, $user);
        RegleMetier::si(strtolower($fichier->getClientOriginalExtension()) !== 'xlsx', 'Seul le format .xlsx est accepté.');
        $chemin = $fichier->storeAs('organisations/'.Tenant::exiger().'/imports', Str::uuid().'.xlsx', 'local');
        $lignes = $this->lire($chemin);
        $controles = [];
        if ($carte = FormatMinistere::reconnaitre($lignes)) {
            $format = FormatMinistere::FORMAT;
            ['rangs' => $traduits, 'controles' => $controles] = $this->ministere->convertir($lignes, $carte, $ptba, SourceFinancement::where('actif', true)->get());
            RegleMetier::si($traduits === [], 'Aucune composante ni activité reconnue sous l\'en-tête « Code | Libellés | … » du fichier.');
            $champs = [...array_keys(self::COLONNES), self::ANOMALIE];
            $entetes = array_values(self::COLONNES);
            $correspondance = array_flip($champs);
            $rangs = array_map(fn ($r) => ['numero' => $r['numero'], 'brut' => array_map(fn ($c) => (string) ($r['valeurs'][$c] ?? ''), $champs)], $traduits);
        } else {
            $format = 'detaille';
            $numeros = array_keys($lignes);
            RegleMetier::si(count($numeros) < 2, 'Le fichier ne contient aucune ligne de données.');
            $entetes = array_map('strval', $lignes[$numeros[0]]);
            $correspondance = [];
            foreach (self::COLONNES as $champ => $libelle) {
                foreach ($entetes as $i => $e) {
                    if (self::cle($e) === self::cle($libelle)) {
                        $correspondance[$champ] = $i;
                        break;
                    }
                }
            }
            $manquantes = array_diff_key(array_intersect_key(self::COLONNES, array_flip(['niveau', 'code', 'parent', 'libelle'])), $correspondance);
            RegleMetier::si($manquantes !== [], 'Format non reconnu. Colonnes absentes : '.implode(', ', $manquantes)
                .'. Partez du modèle (format ministère « Code | Libellés | … | Financement ») ou d\'un PTBA exporté.');
            $rangs = array_map(fn ($n) => ['numero' => $n, 'brut' => array_values($lignes[$n])], array_slice($numeros, 1));
        }
        $import = Import::create(['ptba_id' => $ptba->id, 'user_id' => $user->id, 'nom_fichier' => mb_substr($fichier->getClientOriginalName(), 0, 255), 'chemin' => $chemin,
            'format' => $format, 'entetes' => $entetes, 'correspondance' => $correspondance, 'controles' => $controles, 'statut' => 'televerse']);
        foreach ($rangs as $r) {
            ImportLigne::create(['import_id' => $import->id, 'numero' => $r['numero'], 'brut' => $r['brut']]);
        }
        $this->analyser($import, $majBudget, $user);

        return $import->refresh();
    }

    private static function date(string $v): ?string
    {
        if ($v === '') {
            return null;
        }
        foreach (['d/m/Y', 'Y-m-d'] as $format) {
            $d = \DateTime::createFromFormat('!'.$format, $v);
            if ($d && $d->format($format) === $v) {
                return $d->format('Y-m-d');
            }
        }

        return 'invalide';
    }

    /** Lecture et contrôle ligne par ligne, puis essai à blanc qui applique toutes les règles métier. */
    public function analyser(Import $import, bool $majBudget, User $user): void
    {
        $ptba = $import->ptba;
        $version = $this->exigerCible($ptba, $user);
        RegleMetier::si($import->statut === 'importe', 'Ce fichier a déjà été importé.');
        $sources = SourceFinancement::where('actif', true)->get()->keyBy(fn ($s) => Str::upper($s->code));
        $utilisateurs = User::query()->deLOrganisation()->where('actif', true)->get()->keyBy(fn ($u) => Str::lower($u->email));
        $existants = ElementVersion::with('element')->where('ptba_version_id', $version->id)->get()->keyBy('code');
        // Activités déjà budgétées dans le PTBA : leur budget se modifie dans le PTBA, pas par un nouvel import.
        $budgetees = LigneCout::with('ligne')->where('ptba_version_id', $version->id)->get()->pluck('ligne.ptba_element_id')->filter()
            ->map(fn ($id) => $existants->firstWhere('ptba_element_id', $id)?->code)->filter()->all();
        $types = collect(self::NIVEAUX)->mapWithKeys(fn ($libelle, $type) => [self::cle($libelle) => $type]);

        $lignes = $import->lignes()->get();
        $donnees = [];
        foreach ($lignes as $l) {
            $d = [];
            foreach ([...array_keys(self::COLONNES), self::ANOMALIE] as $champ) {
                $d[$champ] = isset($import->correspondance[$champ]) ? trim((string) ($l->brut[$import->correspondance[$champ]] ?? '')) : '';
            }
            $d['type'] = $types[self::cle($d['niveau'])] ?? null;
            $donnees[$l->id] = $d;
        }
        // Codes déclarés dans le fichier, par type.
        $declares = collect($donnees)->whereIn('type', ['composante', 'activite'])->mapWithKeys(fn ($d) => [$d['code'] => $d['type']]);
        $typeDe = fn (string $code) => $declares[$code] ?? ($existants->get($code)?->element->type);

        $vus = [];
        $signatures = [];
        foreach ($lignes as $l) {
            $d = $donnees[$l->id];
            $erreurs = [];
            $type = $d['type'];
            $requis = fn (string ...$champs) => collect($champs)->filter(fn ($c) => $d[$c] === '')->each(function ($c) use (&$erreurs) {
                $erreurs[] = self::COLONNES[$c].' : valeur obligatoire.';
            });
            if ($d[self::ANOMALIE] !== '') {
                $erreurs[] = $d[self::ANOMALIE];
            }
            foreach (['code' => 40, 'parent' => 40, 'libelle' => 255, 'unite' => 60, 'description' => 5000] as $champ => $max) {
                if (mb_strlen($d[$champ]) > $max) {
                    $erreurs[] = self::COLONNES[$champ].' : texte trop long.';
                }
            }
            foreach (['budget', 'montant', 'cible'] as $champ) {
                $d[$champ.'_n'] = $d[$champ] === '' ? null : Argent::normaliser($d[$champ]);
                if ($d[$champ] !== '' && ($d[$champ.'_n'] === null || ! Argent::positif($d[$champ.'_n'])) && ! ($champ === 'budget' && in_array($type, ['activite', 'marche'], true))) {
                    $erreurs[] = self::COLONNES[$champ].' : « '.$d[$champ].' » n\'est pas un nombre positif.';
                }
            }
            $debut = self::date($d['debut']);
            $fin = self::date($d['fin']);
            if ($type !== 'marche' && ($debut === 'invalide' || $fin === 'invalide')) {
                $erreurs[] = 'Date invalide (jj/mm/aaaa).';
            } elseif (in_array($type, ['activite', 'tdr'], true) && (($debut && ($debut < $ptba->date_debut->toDateString() || $debut > $ptba->date_fin->toDateString()))
                || ($fin && ($fin > $ptba->date_fin->toDateString() || ($debut && $fin < $debut))))) {
                $erreurs[] = 'Période hors de la période du PTBA.';
            }
            $d['debut_n'] = $debut === 'invalide' ? null : $debut;
            $d['fin_n'] = $fin === 'invalide' ? null : $fin;
            $d['responsable_id'] = null;
            if ($d['responsable'] !== '' && in_array($type, ['activite', 'tdr'], true)) {
                $d['responsable_id'] = $utilisateurs->get(Str::lower($d['responsable']))?->id;
                if (! $d['responsable_id']) {
                    $erreurs[] = 'Responsable « '.$d['responsable'].' » introuvable dans l\'organisation.';
                }
            }

            if ($type === null) {
                $erreurs[] = 'Niveau « '.$d['niveau'].' » inconnu ('.implode(', ', self::NIVEAUX).').';
            } elseif (in_array($type, ['composante', 'activite'], true)) {
                $requis('code', 'libelle');
                if (isset($vus['element'][$d['code']])) {
                    $erreurs[] = 'Doublon : le code « '.$d['code'].' » figure déjà à la ligne '.$vus['element'][$d['code']].'.';
                }
                $vus['element'][$d['code']] = $l->numero;
                if (($e = $existants->get($d['code'])) && $e->element->type !== $type) {
                    $erreurs[] = 'Le code « '.$d['code'].' » désigne déjà un autre niveau dans le PTBA.';
                }
                if (($type === 'activite' && $d['parent'] === '' && ! $existants->has($d['code'])) || ($d['parent'] !== '' && $typeDe($d['parent']) !== 'composante')) {
                    $erreurs[] = 'Code parent : indiquez le code d\'une composante.';
                }
            } elseif ($type !== 'marche') {
                $requis('libelle', 'parent');
                if ($d['parent'] !== '' && $typeDe($d['parent']) !== 'activite') {
                    $erreurs[] = 'Code parent : indiquez le code d\'une activité.';
                }
                if ($type === 'resultat') {
                    $requis('unite', 'cible');
                }
                if ($type === 'tdr') {
                    $requis('budget');
                }
                if ($type === 'ligne') {
                    $requis('code', 'source', 'montant');
                    if ($d['source'] !== '' && ! $sources->has(Str::upper($d['source']))) {
                        $erreurs[] = 'Source « '.$d['source'].' » inconnue ou inactive.';
                    }
                    if (in_array($d['parent'], $budgetees, true)) {
                        $erreurs[] = 'L\'activité « '.$d['parent'].' » a déjà un budget dans le PTBA : modifiez-le depuis sa fiche.';
                    }
                    $cle = $d['code'].'|'.Str::upper($d['source']);
                    if (isset($vus['financement'][$cle])) {
                        $erreurs[] = 'Doublon : même ligne et même source qu\'à la ligne '.$vus['financement'][$cle].'.';
                    }
                    $vus['financement'][$cle] = $l->numero;
                    $signature = $d['libelle'].'|'.$d['parent'].'|'.$d['budget'];
                    if (isset($signatures[$d['code']]) && $signatures[$d['code']] !== $signature) {
                        $erreurs[] = 'Ligne « '.$d['code'].' » : informations différentes d\'une ligne précédente.';
                    }
                    $signatures[$d['code']] ??= $signature;
                }
            }
            $donnees[$l->id] = $d;
            $l->update(['donnees' => $d, 'erreurs' => $erreurs]);
        }

        $lignes = $import->lignes()->get();
        $globales = $import->controles ?? [];
        $parSource = [];
        $couts = [];
        foreach ($lignes->filter(fn ($l) => $l->donnees['type'] === 'ligne')->groupBy(fn ($l) => $l->donnees['code']) as $code => $groupe) {
            $finance = Argent::somme($groupe->map(fn ($l) => $l->donnees['montant_n']));
            $cout = $groupe->first()->donnees['budget_n'] ?? $finance;
            $couts[$code] = $cout;
            if (Argent::superieur($finance, $cout)) {
                $globales[] = "Ligne $code : les financements (".Argent::format($finance).') dépassent le coût prévu ('.Argent::format($cout).').';
            }
            foreach ($groupe as $l) {
                $s = Str::upper($l->donnees['source']);
                $parSource[$s] = Argent::plus($parSource[$s] ?? '0', $l->donnees['montant_n']);
            }
        }
        ksort($parSource);
        $nombre = $lignes->sum(fn ($l) => count($l->erreurs ?? []));
        $import->update(['rapport' => ['erreurs_globales' => $globales, 'nombre_erreurs' => 0, 'total_finance' => Argent::somme($parSource), 'total_cout' => Argent::somme($couts),
            'par_source' => $parSource, 'maj_budget' => $majBudget, 'budget_actuel' => $version->budget_total,
            'compte' => $lignes->countBy(fn ($l) => $l->donnees['type'] ?? 'inconnu')->all()]]);

        // Essai à blanc : enveloppes, droits et règles métier sont appliqués puis tout est annulé.
        if ($nombre === 0 && $globales === []) {
            DB::beginTransaction();
            try {
                $this->ecrire($import->refresh(), $user);
            } catch (RegleMetier $e) {
                $globales[] = $e->getMessage();
            } finally {
                DB::rollBack();
            }
        }
        $rapport = $import->refresh()->rapport;
        $import->update(['statut' => $nombre || $globales ? 'en_erreur' : 'pret', 'rapport' => array_merge($rapport, ['erreurs_globales' => $globales, 'nombre_erreurs' => $nombre + count($globales)])]);
    }

    public function importer(Import $import, User $user): void
    {
        $this->exigerCible($import->ptba, $user);
        RegleMetier::si($import->statut !== 'pret', 'Corrigez les erreurs du fichier avant d\'importer.');
        // Revérification au dernier moment : le PTBA a pu changer depuis la prévisualisation.
        $this->analyser($import, (bool) $import->rapport['maj_budget'], $user);
        $import->refresh();
        RegleMetier::si($import->statut !== 'pret', 'Le PTBA a changé depuis la prévisualisation : consultez les nouvelles erreurs.');

        DB::transaction(function () use ($import, $user) {
            $verrou = Import::whereKey($import->id)->lockForUpdate()->first();
            RegleMetier::si($verrou->statut !== 'pret', 'Ce fichier a déjà été importé.');
            $this->ecrire($import, $user);
            $verrou->update(['statut' => 'importe', 'importe_le' => now()]);
            Journal::tracer('import', $import->ptba, null, ['fichier' => $import->nom_fichier, 'lignes' => $import->lignes()->count(), 'total' => $import->rapport['total_finance']]);
        });
    }

    /**
     * Budget de chaque activité du fichier : ses lignes cumulées, coût et crédits par source.
     *
     * @return array<string, array{cout: string, credits: array<int, string>}> par code d'activité
     */
    private function budgetsParActivite($donnees): array
    {
        $sources = SourceFinancement::get()->mapWithKeys(fn ($s) => [Str::upper($s->code) => $s->id]);
        $budgets = [];
        foreach ($donnees->where('type', 'ligne')->groupBy('code') as $groupe) {
            $activite = $groupe->first()['parent'];
            $budgets[$activite] ??= ['cout' => '0.00', 'credits' => []];
            $budgets[$activite]['cout'] = Argent::plus($budgets[$activite]['cout'], $groupe->first()['budget_n'] ?? Argent::somme($groupe->pluck('montant_n')));
            foreach ($groupe as $l) {
                $id = $sources[Str::upper($l['source'])];
                $budgets[$activite]['credits'][$id] = Argent::plus($budgets[$activite]['credits'][$id] ?? '0', $l['montant_n']);
            }
        }

        return $budgets;
    }

    /** Écritures par les services métier, du haut vers le bas pour que chaque plafond soit posé avant ce qu'il couvre. */
    private function ecrire(Import $import, User $user): void
    {
        $ptba = $import->ptba()->first();
        $version = $ptba->versionCourante();
        $d = $import->lignes()->get()->pluck('donnees');
        $noeuds = ElementVersion::where('ptba_version_id', $version->id)->get();
        $ids = $noeuds->pluck('ptba_element_id', 'code')->all();
        $budgets = $this->budgetsParActivite($d);
        $ajouter = function (array &$total, array $credits) {
            foreach ($credits as $source => $m) {
                $total[$source] = Argent::plus($total[$source] ?? '0', $m);
            }
        };

        // 1. Budget du PTBA et contributions : l'existant plus le fichier.
        if ($import->rapport['maj_budget']) {
            $contributions = $version->credits()->get()->groupBy('source_id')->map(fn ($g) => Argent::somme($g->pluck('montant')))->all();
            foreach ($budgets as $b) {
                $ajouter($contributions, $b['credits']);
            }
            $total = Argent::plus(Argent::somme($version->couts()->pluck('cout_prevu')), Argent::somme(array_column($budgets, 'cout')));
            $this->structure->definirBudget($version, $total, $contributions, $user);
        }

        // 2. Composantes, parentes d'abord, avec leur enveloppe (saisie ou calculée) et, si elle égale le cumul de
        //    leurs activités, leur répartition par source.
        $composantes = $d->where('type', 'composante')->filter(fn ($c) => ! isset($ids[$c['code']]))->keyBy('code');
        $enveloppe = $this->enveloppesCalculees($d);
        $repartir = function (string $code) use (&$repartir, $d, $budgets, $ajouter): array {
            $parts = [];
            foreach ($d->where('type', 'activite')->where('parent', $code) as $a) {
                $ajouter($parts, $budgets[$a['code']]['credits'] ?? []);
            }
            foreach ($d->where('type', 'composante')->where('parent', $code) as $sous) {
                $ajouter($parts, $repartir($sous['code']));
            }

            return array_filter($parts, fn ($m) => Argent::positif($m));
        };
        while ($composantes->isNotEmpty()) {
            $prete = $composantes->first(fn ($c) => $c['parent'] === '' || isset($ids[$c['parent']]));
            RegleMetier::si($prete === null, 'Les composantes se référencent en boucle ou citent un parent absent.');
            $budget = $prete['budget_n'] ?? $enveloppe($prete['code']);
            $noeud = $this->structure->ajouterElement($version, TypeElement::Composante, $ids[$prete['parent']] ?? null,
                ['code' => $prete['code'], 'libelle' => $prete['libelle'], 'budget' => $budget], $user);
            $parts = $repartir($prete['code']);
            if ($parts && Argent::egal(Argent::somme($parts), $budget)) {
                $this->structure->definirFinancementComposante($noeud, $parts, $user);
            }
            $ids[$prete['code']] = $noeud->ptba_element_id;
            $composantes->forget($prete['code']);
        }

        // 3. Composantes existantes déjà réparties : leur part s'accroît des nouvelles activités (budget mis à jour),
        //    les plus hautes d'abord pour que chaque parent couvre déjà son enfant.
        if ($import->rapport['maj_budget']) {
            $parent = $noeuds->pluck('parent_element_id', 'ptba_element_id')->all();
            $existantes = $noeuds->keyBy('ptba_element_id');
            $hausses = [];
            foreach ($d->where('type', 'activite') as $a) {
                if (! isset($budgets[$a['code']])) {
                    continue;
                }
                for ($code = $a['parent']; $code !== '' && $code !== null;) {
                    $id = $ids[$code] ?? null;
                    if ($id !== null && $existantes->has($id)) {
                        $hausses[$id] ??= [];
                        $ajouter($hausses[$id], $budgets[$a['code']]['credits']);
                        $suivant = $parent[$id] ?? null;
                        $code = $suivant ? $existantes[$suivant]->code : null;
                    } else {
                        $code = $d->where('type', 'composante')->firstWhere('code', $code)['parent'] ?? null;
                    }
                }
            }
            $profondeur = function (int $id) use ($parent) {
                $n = 0;
                for ($p = $parent[$id] ?? null; $p; $p = $parent[$p] ?? null) {
                    $n++;
                }

                return $n;
            };
            uksort($hausses, fn ($a, $b) => $profondeur($a) <=> $profondeur($b));
            foreach ($hausses as $id => $hausse) {
                $parts = ComposanteFinancement::where('ptba_version_id', $version->id)->where('ptba_element_id', $id)->pluck('montant', 'source_id')
                    ->map(fn ($m) => Argent::str((string) $m))->all();
                if ($parts) {
                    $ajouter($parts, $hausse);
                    $this->structure->definirFinancementComposante($existantes[$id], $parts, $user);
                }
            }
        }

        // 4. Activités, puis leur budget par source.
        foreach ($d->where('type', 'activite') as $a) {
            $ids[$a['code']] ??= $this->structure->ajouterElement($version, TypeElement::Activite, $ids[$a['parent']] ?? null, [
                'code' => $a['code'], 'libelle' => $a['libelle'], 'date_debut' => $a['debut_n'], 'date_fin' => $a['fin_n'], 'responsable_id' => $a['responsable_id'],
                'description' => ($a['description'] ?? '') ?: null], $user)->ptba_element_id;
        }
        foreach ($budgets as $code => $b) {
            $noeud = ElementVersion::with('version')->where('ptba_version_id', $version->id)->where('ptba_element_id', $ids[$code] ?? 0)->firstOrFail();
            $this->structure->definirBudgetActivite($noeud, $b['cout'], $b['credits'], $user);
        }
        // 5. Résultats attendus.
        foreach ($d->where('type', 'resultat') as $r) {
            $this->structure->enregistrerIndicateur($version, $ids[$r['parent']], ['libelle' => $r['libelle'], 'unite' => $r['unite'], 'cible' => $r['cible_n']], [], $user);
        }
        // 6. TDR.
        foreach ($d->where('type', 'tdr') as $t) {
            $this->tdrs->creer($ptba, $ids[$t['parent']], ['titre' => $t['libelle'], 'montant' => $t['budget_n'], 'date_debut' => $t['debut_n'], 'date_fin' => $t['fin_n'], 'responsable_id' => $t['responsable_id']], $user);
        }
    }

    /** Enveloppe d'une composante sans budget saisi : le plus grand des budgets de ses activités ou de leurs TDR. */
    private function enveloppesCalculees($donnees): callable
    {
        $lignes = $donnees->where('type', 'ligne')->groupBy('code')
            ->map(fn ($g) => ['parent' => $g->first()['parent'], 'montant' => $g->first()['budget_n'] ?? Argent::somme($g->pluck('montant_n'))]);
        $calculer = function (string $code) use (&$calculer, $donnees, $lignes): array {
            $budget = '0.00';
            $tdr = '0.00';
            foreach ($donnees->where('type', 'activite')->where('parent', $code) as $a) {
                $budget = Argent::plus($budget, Argent::somme($lignes->where('parent', $a['code'])->pluck('montant')));
                $tdr = Argent::plus($tdr, Argent::somme($donnees->where('type', 'tdr')->where('parent', $a['code'])->pluck('budget_n')));
            }
            foreach ($donnees->where('type', 'composante')->where('parent', $code) as $sous) {
                [$b, $t] = $calculer($sous['code']);
                $budget = Argent::plus($budget, $sous['budget_n'] ?? Argent::max($b, $t));
                $tdr = Argent::plus($tdr, $t);
            }

            return [$budget, $tdr];
        };

        return function (string $code) use ($calculer): string {
            [$budget, $tdr] = $calculer($code);

            return Argent::max($budget, $tdr);
        };
    }
}
