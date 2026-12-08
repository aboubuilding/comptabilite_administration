<?php

namespace App\Imports;

use App\Enums\TypeElement;
use App\Models\ComposanteFinancement;
use App\Models\Credit;
use App\Models\ElementVersion;
use App\Models\Import;
use App\Models\ImportLigne;
use App\Models\Indicateur;
use App\Models\IndicateurCible;
use App\Models\LigneBudgetaire;
use App\Models\LigneCout;
use App\Models\Marche;
use App\Models\PositionCredit;
use App\Models\Programmation;
use App\Models\ProgrammationFinanciere;
use App\Models\Ptba;
use App\Models\PtbaVersion;
use App\Models\SourceFinancement;
use App\Models\Tdr;
use App\Models\User;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Services\Ptba\StructurePtbaService;
use App\Services\TdrService;
use App\Support\Argent;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Import d'un PTBA. Deux formats sont reconnus :
 * - détaillé (colonne « Niveau ») : composantes, répartitions par source, activités (et leur programmation financière),
 *   résultats attendus, lignes, TDR ; c'est le format de l'export ;
 * - ministère (modèle « ptba.xlsx ») : traduit en format détaillé par FormatMinistere.
 * Les lignes budgétaires du fichier se cumulent par activité et par source : c'est le budget de l'activité (lot 3).
 * Une composante sans répartition dans le fichier reçoit le cumul de ses activités, réparti par source.
 * Réimport (lot 4) : le fichier décrit tout le PTBA. Chaque élément est reconnu par son code : créé s'il est nouveau,
 * mis à jour s'il a changé ; un élément du PTBA absent du fichier est retiré, sauf s'il porte déjà une exécution
 * (l'import est alors refusé). Rien n'est écrit avant « Importer », et l'import est tout ou rien.
 */
class ImportPtbaService
{
    public const MAX_LIGNES = 2000;

    /** colonne => intitulé dans le fichier */
    public const COLONNES = [
        'niveau' => 'Niveau', 'code' => 'Code', 'parent' => 'Code parent', 'libelle' => 'Intitulé', 'budget' => 'Budget (FCFA)',
        'source' => 'Source', 'montant' => 'Montant financé (FCFA)', 'unite' => 'Unité', 'cible' => 'Cible',
        'responsable' => 'Courriel du responsable', 'debut' => 'Début', 'fin' => 'Fin', 'description' => 'Description',
        'm1' => 'Prog. janv. (FCFA)', 'm2' => 'Prog. févr. (FCFA)', 'm3' => 'Prog. mars (FCFA)', 'm4' => 'Prog. avr. (FCFA)',
        'm5' => 'Prog. mai (FCFA)', 'm6' => 'Prog. juin (FCFA)', 'm7' => 'Prog. juil. (FCFA)', 'm8' => 'Prog. août (FCFA)',
        'm9' => 'Prog. sept. (FCFA)', 'm10' => 'Prog. oct. (FCFA)', 'm11' => 'Prog. nov. (FCFA)', 'm12' => 'Prog. déc. (FCFA)',
    ];

    /** État d'une ligne à l'import => libellé affiché */
    public const ETATS = ['nouvelle' => 'Nouvelle', 'maj' => 'Mise à jour', 'inchangee' => 'Inchangée'];

    /** Anomalie relevée à la lecture d'un classeur au format ministère, reportée sur sa ligne. */
    private const ANOMALIE = 'anomalie';

    /** type interne => libellé de la colonne « Niveau » */
    public const NIVEAUX = [
        'composante' => 'Composante', 'part' => 'Répartition par source', 'activite' => 'Activité', 'resultat' => 'Résultat attendu',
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
        $etat = $this->etatActuel($version);
        $existants = $etat['noeuds'];
        $avecMois = self::avecProgrammation($import);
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

            $e = in_array($type, ['composante', 'activite'], true) ? $existants->get($d['code']) : null;
            if ($type === null) {
                $erreurs[] = 'Niveau « '.$d['niveau'].' » inconnu ('.implode(', ', self::NIVEAUX).').';
            } elseif (in_array($type, ['composante', 'activite'], true)) {
                $requis('code', 'libelle');
                if (isset($vus['element'][$d['code']])) {
                    $erreurs[] = 'Doublon : le code « '.$d['code'].' » figure déjà à la ligne '.$vus['element'][$d['code']].'.';
                }
                $vus['element'][$d['code']] = $l->numero;
                if ($e && $e->element->type !== $type) {
                    $erreurs[] = 'Le code « '.$d['code'].' » désigne déjà un autre niveau dans le PTBA.';
                }
                if (($type === 'activite' && $d['parent'] === '' && ! $existants->has($d['code'])) || ($d['parent'] !== '' && $typeDe($d['parent']) !== 'composante')) {
                    $erreurs[] = 'Code parent : indiquez le code d\'une composante.';
                }
                if ($e && $e->element->type === $type) {
                    $parentActuel = $etat['codeDe'][$e->parent_element_id] ?? '';
                    if (($d['parent'] !== '' || $type === 'composante') && $d['parent'] !== $parentActuel) {
                        $erreurs[] = 'Code parent : « '.$d['code'].' » est '.($parentActuel === '' ? 'à la racine' : 'dans « '.$parentActuel.' »').' du PTBA ; un import ne déplace pas un élément.';
                    }
                }
                $d['mois_n'] = [];
                foreach (range(1, 12) as $m) {
                    $v = $type === 'activite' && $avecMois ? $d['m'.$m] : '';
                    if ($v !== '') {
                        $x = Argent::normaliser($v);
                        if ($x === null || Argent::cmp($x, 0) < 0) {
                            $erreurs[] = self::COLONNES['m'.$m].' : « '.$v.' » n\'est pas un montant positif.';
                        } elseif (Argent::positif($x)) {
                            $d['mois_n'][$m] = $x;
                        }
                    }
                }
            } elseif ($type === 'part') {
                $requis('parent', 'source', 'montant');
                if ($d['parent'] !== '' && $typeDe($d['parent']) !== 'composante') {
                    $erreurs[] = 'Code parent : indiquez le code d\'une composante.';
                }
                if ($d['source'] !== '' && ! $sources->has(Str::upper($d['source']))) {
                    $erreurs[] = 'Source « '.$d['source'].' » inconnue ou inactive.';
                }
                $cle = $d['parent'].'|'.Str::upper($d['source']);
                if (isset($vus['part'][$cle])) {
                    $erreurs[] = 'Doublon : même composante et même source qu\'à la ligne '.$vus['part'][$cle].'.';
                }
                $vus['part'][$cle] = $l->numero;
            } elseif ($type !== 'marche') {
                $requis('libelle', 'parent');
                if ($d['parent'] !== '' && $typeDe($d['parent']) !== 'activite') {
                    $erreurs[] = 'Code parent : indiquez le code d\'une activité.';
                }
                if ($type === 'resultat') {
                    $requis('unite', 'cible');
                    $cle = $d['parent'].'|'.self::cle($d['libelle']);
                    if (isset($vus['resultat'][$cle])) {
                        $erreurs[] = 'Doublon : même résultat attendu de la même activité qu\'à la ligne '.$vus['resultat'][$cle].'.';
                    }
                    $vus['resultat'][$cle] = $l->numero;
                }
                if ($type === 'tdr') {
                    $requis('budget');
                    $actuel = $etat['tdrs'][$d['parent']][self::cle($d['libelle'])] ?? null;
                    if ($actuel !== null && $d['budget_n'] !== null && ! Argent::egal($actuel, $d['budget_n'])) {
                        $erreurs[] = 'Ce TDR existe déjà pour '.Argent::format($actuel).' : un import ne modifie pas un TDR, faites-le depuis sa fiche.';
                    }
                }
                if ($type === 'ligne') {
                    $requis('code', 'source', 'montant');
                    if ($d['source'] !== '' && ! $sources->has(Str::upper($d['source']))) {
                        $erreurs[] = 'Source « '.$d['source'].' » inconnue ou inactive.';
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

        // Ce que fera l'import : état de chaque ligne, retraits et leurs empêchements.
        $plan = $this->plan(collect($donnees)->filter(fn ($x) => $x['type'] !== null), $etat);
        foreach ($lignes as $l) {
            [$etatLigne, $changements] = $this->comparer($donnees[$l->id], $etat, $plan, $avecMois);
            $l->update(['donnees' => array_merge($donnees[$l->id], ['etat' => $etatLigne, 'changements' => $changements])]);
        }

        $lignes = $import->lignes()->get();
        $globales = array_merge($import->controles ?? [], $plan['erreurs']);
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
            'compte' => $lignes->countBy(fn ($l) => $l->donnees['type'] ?? 'inconnu')->all(),
            'etats' => $lignes->filter(fn ($l) => isset(self::ETATS[$l->donnees['etat'] ?? '']))->countBy(fn ($l) => $l->donnees['etat'])->all(),
            'retraits' => $plan['retraits']->map(fn ($n) => ['niveau' => self::NIVEAUX[$n->element->type] ?? $n->element->type, 'code' => $n->code, 'libelle' => $n->libelle])->values()->all(),
            'resultats_retires' => array_map(fn ($r) => ['activite' => $r['activite'], 'libelle' => $r['indicateur']->libelle], $plan['resultats_retires'])]]);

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
                $id = $sources[Str::upper($l['source'])] ?? null;
                if ($id === null || $l['montant_n'] === null) {
                    continue; // erreur déjà signalée sur la ligne
                }
                $budgets[$activite]['credits'][$id] = Argent::plus($budgets[$activite]['credits'][$id] ?? '0', $l['montant_n']);
            }
        }

        return $budgets;
    }

    /**
     * État du PTBA avant import, par code : éléments, budgets des activités, répartitions des composantes,
     * résultats attendus, TDR et programmation financière.
     */
    private function etatActuel(PtbaVersion $version): array
    {
        $noeuds = ElementVersion::with('element')->where('ptba_version_id', $version->id)->get()->keyBy('code');
        $codeDe = $noeuds->mapWithKeys(fn ($n) => [$n->ptba_element_id => $n->code])->all();
        $budgets = [];
        $lignes = LigneBudgetaire::whereIn('ptba_element_id', array_keys($codeDe))->get()->keyBy('id');
        foreach (LigneCout::where('ptba_version_id', $version->id)->whereIn('ligne_budgetaire_id', $lignes->keys())->get() as $c) {
            $code = $codeDe[$lignes[$c->ligne_budgetaire_id]->ptba_element_id];
            $budgets[$code] = ['cout' => Argent::str((string) $c->cout_prevu), 'credits' => [], 'ligne_id' => $c->ligne_budgetaire_id];
        }
        foreach (Credit::where('ptba_version_id', $version->id)->whereIn('ligne_budgetaire_id', $lignes->keys())->get() as $c) {
            $code = $codeDe[$lignes[$c->ligne_budgetaire_id]->ptba_element_id];
            $budgets[$code] ??= ['cout' => '0.00', 'credits' => [], 'ligne_id' => $c->ligne_budgetaire_id];
            $budgets[$code]['credits'][$c->source_id] = Argent::plus($budgets[$code]['credits'][$c->source_id] ?? '0', (string) $c->montant);
        }
        $parts = [];
        foreach (ComposanteFinancement::where('ptba_version_id', $version->id)->get() as $p) {
            $parts[$codeDe[$p->ptba_element_id] ?? ''][$p->source_id] = Argent::str((string) $p->montant);
        }
        $resultats = [];
        $cibles = IndicateurCible::where('ptba_version_id', $version->id)->get()->keyBy('indicateur_id');
        $mois = Programmation::where('ptba_version_id', $version->id)->get()->groupBy('indicateur_id');
        foreach (Indicateur::whereIn('id', $cibles->keys())->get() as $i) {
            if (isset($codeDe[$i->ptba_element_id])) {
                $resultats[$codeDe[$i->ptba_element_id]][self::cle($i->libelle)] = ['indicateur' => $i, 'cible' => $cibles[$i->id],
                    'mois' => ($mois[$i->id] ?? collect())->mapWithKeys(fn ($p) => [$p->mois => (string) $p->quantite])->all()];
            }
        }
        $tdrs = [];
        foreach (Tdr::where('ptba_id', $version->ptba_id)->where('statut', 'actif')->get() as $t) {
            if (isset($codeDe[$t->activite_element_id])) {
                $tdrs[$codeDe[$t->activite_element_id]][self::cle($t->titre)] = Argent::str((string) $t->montant);
            }
        }
        $programmes = [];
        foreach (ProgrammationFinanciere::where('ptba_version_id', $version->id)->get() as $p) {
            $programmes[$codeDe[$p->ptba_element_id] ?? ''][$p->mois] = Argent::str((string) $p->montant);
        }

        return compact('noeuds', 'codeDe', 'budgets', 'parts', 'resultats', 'tdrs', 'programmes');
    }

    /** Montants par source égaux, les sources absentes valant zéro. */
    private static function memesMontants(array $a, array $b): bool
    {
        foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $k) {
            if (! Argent::egal($a[$k] ?? '0', $b[$k] ?? '0')) {
                return false;
            }
        }

        return true;
    }

    /** Montants par source lisibles : « ETAT 5 000 000 ; BM 2 000 000 ». */
    private static function parSourceLisible(array $montants): string
    {
        $codes = SourceFinancement::pluck('code', 'id');

        return collect($montants)->filter(fn ($m) => Argent::positif($m))->map(fn ($m, $id) => ($codes[$id] ?? '?').' '.Argent::format($m, false))->implode(' ; ') ?: 'aucun';
    }

    /**
     * Ce que l'import fera, calculé une seule fois pour la prévisualisation et l'écriture : budgets des activités,
     * enveloppe et répartition de chaque composante, éléments et résultats retirés.
     */
    private function plan(Collection $d, array $etat): array
    {
        $budgets = $this->budgetsParActivite($d);
        $sources = SourceFinancement::get()->mapWithKeys(fn ($s) => [Str::upper($s->code) => $s->id]);
        $partsFichier = [];
        foreach ($d->where('type', 'part') as $p) {
            if (isset($sources[Str::upper($p['source'])]) && $p['montant_n'] !== null) {
                $id = $sources[Str::upper($p['source'])];
                $partsFichier[$p['parent']][$id] = Argent::plus($partsFichier[$p['parent']][$id] ?? '0', $p['montant_n']);
            }
        }
        $ajouter = function (array &$total, array $credits) {
            foreach ($credits as $source => $m) {
                $total[$source] = Argent::plus($total[$source] ?? '0', $m);
            }
        };
        $cumul = function (string $code) use (&$cumul, $d, $budgets, $ajouter): array {
            $parts = [];
            foreach ($d->where('type', 'activite')->where('parent', $code) as $a) {
                $ajouter($parts, $budgets[$a['code']]['credits'] ?? []);
            }
            foreach ($d->where('type', 'composante')->where('parent', $code) as $sous) {
                $ajouter($parts, $cumul($sous['code']));
            }

            return array_filter($parts, fn ($m) => Argent::positif($m));
        };
        $enveloppe = $this->enveloppesCalculees($d);
        $composantes = [];
        $erreurs = [];
        foreach ($d->where('type', 'composante') as $c) {
            $code = $c['code'];
            if (isset($partsFichier[$code])) {
                // Répartition écrite dans le fichier : le budget en est la somme.
                $parts = array_filter($partsFichier[$code], fn ($m) => Argent::positif($m));
                $budget = Argent::somme($parts);
                if ($c['budget_n'] !== null && ! Argent::egal($c['budget_n'], $budget)) {
                    $erreurs[] = "Composante $code : sa répartition par source (".Argent::format($budget).') diffère de son budget ('.Argent::format($c['budget_n']).').';
                }
            } else {
                // Sinon : une composante existante non répartie le reste ; une répartition existante est gardée si
                // elle égale encore l'enveloppe ; à défaut (et pour une nouvelle composante), le cumul de ses
                // activités s'il égale l'enveloppe.
                $budget = $c['budget_n'] ?? $enveloppe($code);
                $calcul = $cumul($code);
                $existe = $etat['noeuds']->has($code);
                $actuelles = $etat['parts'][$code] ?? [];
                $parts = match (true) {
                    $existe && $actuelles === [] => [],
                    $actuelles !== [] && Argent::egal(Argent::somme($actuelles), $budget) => $actuelles,
                    $calcul !== [] && Argent::egal(Argent::somme($calcul), $budget) => $calcul,
                    default => [],
                };
            }
            $composantes[$code] = ['budget' => $budget, 'parts' => $parts];
        }

        // Éléments du PTBA absents du fichier : retirés, sauf ce qui porte déjà une exécution.
        $declares = $d->whereIn('type', ['composante', 'activite'])->pluck('code')->flip();
        $retraits = $etat['noeuds']->reject(fn ($n, $code) => isset($declares[$code]));
        foreach ($retraits as $code => $n) {
            if ($n->element->type === TypeElement::Activite->value) {
                $positions = isset($etat['budgets'][$code]) ? PositionCredit::where('ligne_budgetaire_id', $etat['budgets'][$code]['ligne_id'])->pluck('id')->all() : [];
                $engage = $positions ? app(CreditRepositoryInterface::class)->engageActif($positions) : '0';
                if (Argent::positif($engage)) {
                    $erreurs[] = "Activité $code absente du fichier : ".Argent::format($engage).' y sont engagés, elle ne peut pas être retirée. Gardez-la dans le fichier.';
                } elseif (Tdr::where('activite_element_id', $n->ptba_element_id)->where('statut', 'actif')->exists()
                    || Marche::where('activite_element_id', $n->ptba_element_id)->whereNotIn('statut', ['annule', 'resilie'])->exists()) {
                    $erreurs[] = "Activité $code absente du fichier : des TDR ou des marchés s'y appuient, elle ne peut pas être retirée. Gardez-la dans le fichier.";
                }
            } elseif ($etat['noeuds']->contains(fn ($e) => $e->parent_element_id === $n->ptba_element_id && isset($declares[$e->code]))) {
                $erreurs[] = "Composante $code absente du fichier alors qu'elle contient des éléments du fichier : ajoutez-la au fichier.";
            }
        }
        foreach ($d->whereIn('type', ['composante', 'activite']) as $x) {
            if ($x['parent'] !== '' && $retraits->has($x['parent'])) {
                $erreurs[] = "« {$x['code']} » se place dans « {$x['parent']} », absent du fichier et donc retiré : ajoutez « {$x['parent']} » au fichier.";
            }
        }
        $resultatsRetires = [];
        foreach ($etat['resultats'] as $activite => $liste) {
            if (! isset($declares[$activite])) {
                continue; // retirés avec leur activité
            }
            $gardes = $d->where('type', 'resultat')->where('parent', $activite)->map(fn ($r) => self::cle($r['libelle']))->flip();
            foreach ($liste as $cle => $r) {
                if (! isset($gardes[$cle])) {
                    $resultatsRetires[] = ['activite' => $activite, 'indicateur' => $r['indicateur']];
                    if ($r['indicateur']->realisations()->whereNull('annule_le')->exists()) {
                        $erreurs[] = "Résultat attendu « {$r['indicateur']->libelle} » de l'activité $activite absent du fichier : des réalisations y sont saisies. Gardez-le dans le fichier.";
                    }
                }
            }
        }

        return ['budgets' => $budgets, 'composantes' => $composantes, 'retraits' => $retraits, 'resultats_retires' => $resultatsRetires, 'erreurs' => $erreurs];
    }

    /** État de chaque ligne (nouvelle, mise à jour, inchangée) et changements lisibles, pour la prévisualisation. */
    private function comparer(array $d, array $etat, array $plan, bool $avecMois): array
    {
        $e = $etat['noeuds']->get($d['code']);
        $changements = [];
        $avant = fn (string $libelle, ?string $ancien, ?string $nouveau) => $ancien === $nouveau ? null : "$libelle : « ".($ancien ?? '').' » → « '.($nouveau ?? '').' »';
        switch ($d['type']) {
            case 'composante':
                if (! $e) {
                    return ['nouvelle', []];
                }
                $p = $plan['composantes'][$d['code']];
                $changements[] = $avant('Intitulé', $e->libelle, $d['libelle']);
                if (! Argent::egal((string) ($e->budget ?? '0'), $p['budget'])) {
                    $changements[] = 'Budget : '.Argent::format((string) ($e->budget ?? '0')).' → '.Argent::format($p['budget']);
                }
                if (! self::memesMontants($etat['parts'][$d['code']] ?? [], $p['parts'])) {
                    $changements[] = 'Répartition : '.self::parSourceLisible($etat['parts'][$d['code']] ?? []).' → '.self::parSourceLisible($p['parts']);
                }
                break;
            case 'activite':
                if (! $e) {
                    return ['nouvelle', []];
                }
                $changements[] = $avant('Intitulé', $e->libelle, $d['libelle']);
                $changements[] = $avant('Début', $e->date_debut?->format('d/m/Y'), $d['debut_n'] ? Carbon::parse($d['debut_n'])->format('d/m/Y') : null);
                $changements[] = $avant('Fin', $e->date_fin?->format('d/m/Y'), $d['fin_n'] ? Carbon::parse($d['fin_n'])->format('d/m/Y') : null);
                if ((int) $e->responsable_id !== (int) $d['responsable_id']) {
                    $changements[] = 'Responsable modifié';
                }
                if ((string) $e->description !== $d['description']) {
                    $changements[] = 'Description modifiée';
                }
                $a = $etat['budgets'][$d['code']] ?? ['cout' => '0.00', 'credits' => []];
                $b = $plan['budgets'][$d['code']] ?? ['cout' => '0.00', 'credits' => []];
                if (! Argent::egal($a['cout'], $b['cout']) || ! self::memesMontants($a['credits'], $b['credits'])) {
                    $changements[] = 'Budget : '.Argent::format($a['cout']).' ('.self::parSourceLisible($a['credits']).') → '.Argent::format($b['cout']).' ('.self::parSourceLisible($b['credits']).')';
                }
                if ($avecMois && ! self::memesMontants($etat['programmes'][$d['code']] ?? [], $d['mois_n'])) {
                    $changements[] = 'Programmation financière modifiée';
                }
                break;
            case 'ligne':
                if (! $etat['noeuds']->has($d['parent'])) {
                    return ['nouvelle', []];
                }
                $a = $etat['budgets'][$d['parent']] ?? ['cout' => '0.00', 'credits' => []];
                $b = $plan['budgets'][$d['parent']] ?? ['cout' => '0.00', 'credits' => []];

                return Argent::egal($a['cout'], $b['cout']) && self::memesMontants($a['credits'], $b['credits']) ? ['inchangee', []] : ['maj', ['Budget de l\'activité '.$d['parent'].' modifié']];
            case 'part':
                if (! $etat['noeuds']->has($d['parent'])) {
                    return ['nouvelle', []];
                }

                return self::memesMontants($etat['parts'][$d['parent']] ?? [], $plan['composantes'][$d['parent']]['parts'] ?? []) ? ['inchangee', []] : ['maj', ['Répartition de '.$d['parent'].' modifiée']];
            case 'resultat':
                $r = $etat['resultats'][$d['parent']][self::cle($d['libelle'])] ?? null;
                if (! $r) {
                    return ['nouvelle', []];
                }
                $changements[] = $avant('Unité', $r['indicateur']->unite, $d['unite']);
                if (! Argent::egal((string) $r['cible']->cible, (string) $d['cible_n'])) {
                    $changements[] = 'Cible : '.Argent::format((string) $r['cible']->cible, false).' → '.Argent::format((string) $d['cible_n'], false);
                }
                break;
            case 'tdr':
                return isset($etat['tdrs'][$d['parent']][self::cle($d['libelle'])]) ? ['inchangee', []] : ['nouvelle', []];
            default:
                return [null, []];
        }
        $changements = array_values(array_filter($changements));

        return [$changements ? 'maj' : 'inchangee', $changements];
    }

    /** Le fichier porte-t-il la programmation financière (colonnes « Prog. … » du format détaillé) ? */
    private static function avecProgrammation(Import $import): bool
    {
        return $import->format !== FormatMinistere::FORMAT && collect(range(1, 12))->contains(fn ($m) => isset($import->correspondance['m'.$m]));
    }

    /**
     * Écritures par les services métier, groupées : les plafonds (planchers, enveloppes, sources, projet) ne sont
     * contrôlés qu'une fois, sur le PTBA final, ce qui permet de baisser un montant et d'en relever un autre.
     */
    private function ecrire(Import $import, User $user): void
    {
        $ptba = $import->ptba()->first();
        $version = $ptba->versionCourante();
        $d = $import->lignes()->get()->pluck('donnees')->filter(fn ($x) => ($x['type'] ?? null) !== null);
        $avecMois = self::avecProgrammation($import);
        $majBudget = (bool) $import->rapport['maj_budget'];

        $this->structure->enBloc($version, $user, function (PtbaVersion $v) use ($ptba, $d, $avecMois, $majBudget, $user) {
            $etat = $this->etatActuel($v);
            $plan = $this->plan($d, $etat);
            RegleMetier::si($plan['erreurs'] !== [], $plan['erreurs'][0] ?? '');
            $ids = $etat['noeuds']->map(fn ($n) => $n->ptba_element_id)->all();

            // 1. Retraits : résultats attendus, activités, puis composantes, les plus profondes d'abord.
            foreach ($plan['resultats_retires'] as $r) {
                $this->structure->retirerIndicateur($v, $r['indicateur'], $user);
            }
            $profondeur = function (ElementVersion $n) use ($etat) {
                $p = 0;
                for ($x = $n->parent_element_id; $x; $x = $etat['noeuds']->get($etat['codeDe'][$x] ?? '')?->parent_element_id) {
                    $p++;
                }

                return $p;
            };
            $retraits = $plan['retraits']->sortByDesc(fn ($n) => [$n->element->type === TypeElement::Activite->value ? 1 : 0, $profondeur($n)]);
            foreach ($retraits as $code => $n) {
                $this->structure->retirerElement($n, $user);
                unset($ids[$code]);
            }

            // 2. Composantes, parentes d'abord : créées ou renommées.
            $composantes = $d->where('type', 'composante')->keyBy('code');
            while ($composantes->isNotEmpty()) {
                $prete = $composantes->first(fn ($c) => $c['parent'] === '' || isset($ids[$c['parent']]));
                RegleMetier::si($prete === null, 'Les composantes se référencent en boucle ou citent un parent absent.');
                $code = $prete['code'];
                if ($e = $etat['noeuds']->get($code)) {
                    if ($e->libelle !== $prete['libelle']) {
                        $this->structure->modifierElement($e, ['code' => $code, 'libelle' => $prete['libelle'], 'ordre' => $e->ordre, 'description' => $e->description], $user);
                    }
                } else {
                    $ids[$code] = $this->structure->ajouterElement($v, TypeElement::Composante, $ids[$prete['parent']] ?? null,
                        ['code' => $code, 'libelle' => $prete['libelle'], 'budget' => $plan['composantes'][$code]['budget']], $user)->ptba_element_id;
                }
                $composantes->forget($code);
            }

            // 3. Activités : créées ou mises à jour (les autres champs de la fiche sont conservés).
            foreach ($d->where('type', 'activite') as $a) {
                $champs = ['code' => $a['code'], 'libelle' => $a['libelle'], 'date_debut' => $a['debut_n'], 'date_fin' => $a['fin_n'],
                    'responsable_id' => $a['responsable_id'], 'description' => ($a['description'] ?? '') ?: null];
                if ($e = $etat['noeuds']->get($a['code'])) {
                    $actuels = ['libelle' => $e->libelle, 'date_debut' => $e->date_debut?->toDateString(), 'date_fin' => $e->date_fin?->toDateString(),
                        'responsable_id' => $e->responsable_id, 'description' => $e->description];
                    if (array_diff_assoc(array_map('strval', array_slice($champs, 1)), array_map('strval', $actuels)) !== []) {
                        $this->structure->modifierElement($e, $champs + ['ordre' => $e->ordre] + $e->only(['sans_cout', 'inscrit_pip', 'rubrique_pip_id']), $user);
                    }
                } else {
                    $ids[$a['code']] = $this->structure->ajouterElement($v, TypeElement::Activite, $ids[$a['parent']] ?? null, $champs, $user)->ptba_element_id;
                }
            }
            $noeud = fn (string $code) => ElementVersion::with(['element', 'version'])->where('ptba_version_id', $v->id)->where('ptba_element_id', $ids[$code] ?? 0)->firstOrFail();

            // 4. Budget de chaque activité, s'il a changé.
            foreach ($d->where('type', 'activite') as $a) {
                $avant = $etat['budgets'][$a['code']] ?? ['cout' => '0.00', 'credits' => []];
                $apres = $plan['budgets'][$a['code']] ?? ['cout' => '0.00', 'credits' => []];
                if (! Argent::egal($avant['cout'], $apres['cout']) || ! self::memesMontants($avant['credits'], $apres['credits'])) {
                    $this->structure->definirBudgetActivite($noeud($a['code']), $apres['cout'], $apres['credits'], $user);
                }
            }

            // 5. Enveloppe et répartition par source de chaque composante.
            foreach ($plan['composantes'] as $code => $p) {
                $c = $noeud($code);
                if ($p['parts'] !== []) {
                    $this->structure->definirFinancementComposante($c, $p['parts'], $user);
                } else {
                    if (isset($etat['parts'][$code])) {
                        $this->structure->definirFinancementComposante($c, [], $user);
                    }
                    if (! Argent::egal((string) ($c->budget ?? '0'), $p['budget'])) {
                        $this->structure->definirBudgetComposante($c, $p['budget'], $user);
                    }
                }
            }

            // 6. Budget du PTBA et contributions : ceux du PTBA obtenu, si demandé.
            if ($majBudget) {
                $contributions = Credit::where('ptba_version_id', $v->id)->get()->groupBy('source_id')->map(fn ($g) => Argent::somme($g->pluck('montant')))->all();
                $this->structure->definirBudget($v, Argent::somme(LigneCout::where('ptba_version_id', $v->id)->pluck('cout_prevu')), $contributions, $user);
            }

            // 7. Résultats attendus : créés ou mis à jour (poids, référence et programmation physique conservés).
            foreach ($d->where('type', 'resultat') as $r) {
                $actuel = $etat['resultats'][$r['parent']][self::cle($r['libelle'])] ?? null;
                if (! $actuel) {
                    $this->structure->enregistrerIndicateur($v, $ids[$r['parent']], ['libelle' => $r['libelle'], 'unite' => $r['unite'], 'cible' => $r['cible_n']], [], $user);
                } elseif ($actuel['indicateur']->unite !== $r['unite'] || ! Argent::egal((string) $actuel['cible']->cible, $r['cible_n'])) {
                    $this->structure->enregistrerIndicateur($v, $ids[$r['parent']], ['libelle' => $actuel['indicateur']->libelle, 'unite' => $r['unite'], 'cible' => $r['cible_n'],
                        'poids' => (string) $actuel['indicateur']->poids, 'valeur_reference' => (string) $actuel['cible']->valeur_reference], $actuel['mois'], $user, $actuel['indicateur']);
                }
            }

            // 8. Programmation financière, si le fichier la porte.
            if ($avecMois) {
                foreach ($d->where('type', 'activite') as $a) {
                    if (! self::memesMontants($etat['programmes'][$a['code']] ?? [], $a['mois_n'] ?? [])) {
                        $this->structure->programmerActivite($noeud($a['code']), $a['mois_n'] ?? [], $user);
                    }
                }
            }

            // 9. Nouveaux TDR (un TDR existant ne se modifie pas par import).
            foreach ($d->where('type', 'tdr') as $t) {
                if (! isset($etat['tdrs'][$t['parent']][self::cle($t['libelle'])])) {
                    $this->tdrs->creer($ptba, $ids[$t['parent']], ['titre' => $t['libelle'], 'montant' => $t['budget_n'], 'date_debut' => $t['debut_n'], 'date_fin' => $t['fin_n'], 'responsable_id' => $t['responsable_id']], $user);
                }
            }
        });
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
