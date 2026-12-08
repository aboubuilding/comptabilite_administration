<?php

namespace App\Imports;

use App\Models\ComposanteFinancement;
use App\Models\ProgrammationFinanciere;
use App\Models\Ptba;
use App\Models\SourceFinancement;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\Ptba\ArbreBudgetaire;
use App\Support\Argent;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Classeur Excel d'un PTBA. La feuille « PTBA » suit la déclinaison composantes → activités et se réimporte ;
 * la feuille « Exécution » présente budgets et montants cumulés par niveau.
 */
class ModelePtbaExcel
{
    public function __construct(private readonly ArbreBudgetaire $arbre, private readonly SituationRepositoryInterface $situation) {}

    private function ecrivain(string $chemin): Writer
    {
        $options = new Options;
        foreach ([1 => 18, 2 => 12, 3 => 12, 4 => 60, 5 => 18, 6 => 10, 7 => 20, 8 => 14, 9 => 12, 10 => 28, 11 => 12, 12 => 12, 13 => 40] as $colonne => $largeur) {
            $options->setColumnWidth($largeur, $colonne);
        }
        $writer = new Writer($options);
        $writer->openToFile($chemin);

        return $writer;
    }

    private static function rang(array $valeurs): array
    {
        return array_values(array_merge(array_fill_keys(array_keys(ImportPtbaService::COLONNES), ''), $valeurs));
    }

    /** Texte neutralisé : une cellule ne doit jamais s'exécuter comme une formule. */
    private static function texte(?string $v): string
    {
        $v = (string) $v;

        return $v !== '' && str_contains('=+-@', $v[0]) ? "'".$v : $v;
    }

    private static function nombre(?string $montant): string|float
    {
        return $montant === null ? '' : (float) $montant; // calculs faits en décimal ; la cellule est un nombre
    }

    private function aide(Writer $writer): void
    {
        $writer->addNewSheetAndMakeItCurrent()->setName('Aide');
        foreach ([
            'Seule la première feuille est importée. Une ligne par élément ; la colonne « Niveau » dit de quoi il s\'agit.',
            'Composante : code, intitulé, « Code parent » vide ou code d\'une composante, budget (vide : calculé d\'après ses activités).',
            'Répartition par source : « Code parent » = composante, source, montant financé. Une ligne par source ; le budget de la composante en est la somme. Sans ces lignes, une nouvelle composante reçoit le cumul de ses activités.',
            'Activité : code, intitulé, « Code parent » = composante ; responsable, début, fin et description facultatifs. Colonnes « Prog. … » : programmation financière mensuelle (facultative, au plus son budget).',
            'Résultat attendu : « Code parent » = activité, intitulé, unité, cible.',
            'Ligne budgétaire : code, « Code parent » = activité, intitulé, source, montant financé. Une ligne par source. « Budget » = coût prévu (vide : somme des financements).',
            'TDR : « Code parent » = activité, intitulé, budget = montant. Le code est attribué par l\'application.',
            'Marché : présenté à titre d\'information ; il n\'est pas importé (titulaire et passation se saisissent dans l\'application).',
            'Le budget des activités d\'une composante, et le total de ses TDR et marchés, ne peuvent pas dépasser son budget.',
            'Réimport : le fichier décrit tout le PTBA. Chaque élément est reconnu par son code : créé s\'il est nouveau, mis à jour s\'il a changé, laissé tel quel sinon.',
            'Un élément du PTBA absent du fichier est retiré ; l\'import est refusé s\'il porte déjà des dépenses engagées, des TDR, des marchés ou des réalisations. Un TDR existant ne se modifie pas par import.',
        ] as $ligne) {
            $writer->addRow(Row::fromValues([$ligne]));
        }
    }

    /**
     * Modèle au format du ministère (celui de « ptba.xlsx ») : en-tête sur deux lignes, une colonne par source de
     * financement, indicateurs, période mensuelle et acteurs. Exemple à remplacer ; lu par FormatMinistere.
     */
    public function modeleMinistere(): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'modele');
        $options = new Options;
        foreach ([1 => 10, 2 => 60, 3 => 8, 4 => 18, 5 => 16, 6 => 16, 7 => 16, 8 => 36, 9 => 30, 10 => 12, 11 => 12, 24 => 16, 25 => 22] as $colonne => $largeur) {
            $options->setColumnWidth($largeur, $colonne);
        }
        $options->setColumnWidthForRange(4, 12, 23);
        // Colonnes (base 0) : A code, B libellé, C poids, D budget, E-G sources, H résultats, I indicateur, J unité, K cible, L-W mois, X-Y acteurs.
        foreach ([[4, 6, 6], [11, 22, 6], [23, 24, 6], [0, 24, 1]] as [$de, $a, $rang]) {
            $options->mergeCells($de, $rang, $a, $rang);
        }
        $writer = new Writer($options);
        $writer->openToFile($chemin);
        $writer->getCurrentSheet()->setName('PTBA');
        $gras = (new Style)->setFontBold();
        $entete = (new Style)->setFontBold()->setBackgroundColor('E3F0E9')->setShouldWrapText();
        $composante = (new Style)->setFontBold()->setBackgroundColor('CFE3D8');
        $resultat = (new Style)->setFontBold()->setFontItalic();
        $annee = now()->year;
        $mois = ['J', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'];
        $rang = fn (array $valeurs) => array_replace(array_fill(0, 25, ''), $valeurs);
        $writer->addRow(Row::fromValues($rang([0 => 'INTITULÉ DU PROJET OU DU PROGRAMME']), $gras));
        $writer->addRow(Row::fromValues($rang([1 => 'Ministère / Institution : ']), $gras));
        $writer->addRow(Row::fromValues($rang([1 => 'Projet : ']), $gras));
        $writer->addRow(Row::fromValues($rang([1 => "Plan de travail et budget annuel $annee"]), $gras));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues($rang([0 => 'Code', 1 => 'Libellés', 2 => 'Poids', 3 => 'Budget prévisionnel', 4 => 'Financement (FCFA)', 7 => 'Résultats',
            8 => 'Indicateur de mesure', 9 => 'Unité', 10 => 'Valeur cible', 11 => 'Période de réalisation', 23 => 'Acteurs']), $entete));
        $writer->addRow(Row::fromValues($rang([3 => 'FCFA', 4 => 'ETAT', 5 => 'BAILLEUR 1', 6 => 'BAILLEUR 2'] + array_combine(range(11, 22), $mois)
            + [23 => 'Responsables', 24 => 'Structures impliquées']), $entete));
        // Lignes 8 à 13 ; le total renvoie aux activités (lignes 10, 11 et 13).
        $activite = fn (int $r, string $libelle, array $montants, string $res, string $ind, string $unite, string $cible, array $coches, string $resp) => Row::fromValues($rang(
            [1 => $libelle, 2 => "=D$r/D\$14", 3 => "=SUM(E$r:G$r)", 4 => $montants[0], 5 => $montants[1], 6 => $montants[2], 7 => $res, 8 => $ind, 9 => $unite, 10 => $cible, 23 => $resp]
            + array_fill_keys(array_map(fn ($m) => 10 + $m, $coches), 'x')));
        $writer->addRow(Row::fromValues($rang([1 => 'Composante 1 : Renforcement des capacités (EXEMPLE)']), $composante));
        $writer->addRow(Row::fromValues($rang([1 => 'Résultat 1.1 Les capacités des agents sont renforcées', 3 => '=D10+D11']), $resultat));
        $writer->addRow($activite(10, 'Activité 1.1.1 : Former les agents à la gestion axée sur les résultats', [5000000, 10000000, 0],
            'Agents formés', "Nombre d'agents formés\nNombre de sessions", "Nombre\nNombre", "60\n3", [2, 3, 4], 'DPSE'));
        $writer->addRow($activite(11, 'Activité 1.1.2 : Acquérir du matériel informatique', [8000000, 0, 0],
            'Matériel acquis', "Nombre d'ordinateurs", 'Nombre', '20', [6], 'DAF'));
        $writer->addRow(Row::fromValues($rang([1 => 'Composante 2 : Gestion du projet (EXEMPLE)']), $composante));
        $writer->addRow($activite(13, 'Activité 2.1.1 : Missions de suivi', [3000000, 0, 0], 'Missions réalisées', 'Nombre de missions', 'Nombre', '4', [3, 6, 9, 12], 'UGP'));
        $writer->addRow(Row::fromValues($rang([0 => 'Total général', 2 => '=D14/D14', 3 => '=D10+D11+D13', 4 => '=E10+E11+E13', 5 => '=F10+F11+F13', 6 => '=G10+G11+G13']), $entete));

        $writer->addNewSheetAndMakeItCurrent()->setName('Aide');
        foreach ([
            'Seule la première feuille est importée. Choisissez le PTBA destinataire au téléversement : l\'année du fichier doit être la sienne.',
            'En-tête (deux lignes) : gardez les intitulés « Code », « Libellés », « Budget prévisionnel », « Financement », « Résultats », « Indicateur de mesure », « Unité », « Valeur cible », « Période de réalisation », « Acteurs ».',
            'Financement : une colonne par source. Sous « Financement », écrivez le code ou le libellé d\'une source active de l\'application (ex. ETAT, PNUD ; « PNUD (Don) » est accepté). Ajoutez ou retirez des colonnes au besoin.',
            '« Composante 2 : intitulé » crée la composante C2 ; son budget est calculé d\'après ses activités.',
            '« Résultat 2.1 … » sert à la présentation : il n\'est pas importé, ses activités sont rattachées à la composante.',
            '« Activité 2.1.1 : intitulé » crée l\'activité A2.1.1 et sa ligne budgétaire L2.1.1, avec un crédit par source non nulle.',
            'Budget prévisionnel : contrôlé ; il doit égaler la somme des financements de la ligne. Le « Total général » doit égaler la somme des activités.',
            'Indicateur, unité, cible : un résultat attendu par indicateur. Plusieurs indicateurs dans une cellule : un par ligne (Alt+Entrée), unités et cibles dans le même ordre.',
            'Période de réalisation : cochez les mois (x). Premier et dernier mois cochés = début et fin de l\'activité.',
            'Résultats et Acteurs vont dans la description de l\'activité. Poids et colonne Code sont facultatifs.',
            'Rien n\'est enregistré avant « Importer » : la prévisualisation signale chaque erreur avec son numéro de ligne Excel.',
        ] as $ligne) {
            $writer->addRow(Row::fromValues([$ligne]));
        }
        $writer->close();

        return $chemin;
    }

    /** Modèle vide accompagné d'un exemple. */
    public function modele(): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'modele');
        $writer = $this->ecrivain($chemin);
        $writer->getCurrentSheet()->setName('PTBA');
        $writer->addRow(Row::fromValues(array_values(ImportPtbaService::COLONNES), (new Style)->setFontBold()->setBackgroundColor('E3F0E9')));
        foreach ([
            ['niveau' => 'Composante', 'code' => 'C1', 'libelle' => 'Développement des compétences', 'budget' => '10000000'],
            ['niveau' => 'Activité', 'code' => 'A1.1', 'parent' => 'C1', 'libelle' => 'Former les cadres', 'debut' => '01/02/2026', 'fin' => '30/11/2026'],
            ['niveau' => 'Résultat attendu', 'parent' => 'A1.1', 'libelle' => 'Cadres formés', 'unite' => 'personnes', 'cible' => '60'],
            ['niveau' => 'Ligne budgétaire', 'code' => 'L1', 'parent' => 'A1.1', 'libelle' => 'Frais de formation', 'source' => 'ETAT', 'montant' => '8000000'],
            ['niveau' => 'TDR', 'parent' => 'A1.1', 'libelle' => 'Mission de formation', 'budget' => '5000000'],
        ] as $exemple) {
            $writer->addRow(Row::fromValues(self::rang($exemple)));
        }
        $this->aide($writer);
        $writer->close();

        return $chemin;
    }

    public function exporter(Ptba $ptba): string
    {
        $version = $ptba->versionCourante();
        $arbre = $this->arbre->construire($ptba, $version, $this->situation->lignes(['ptba_id' => $ptba->id]));
        $chemin = tempnam(sys_get_temp_dir(), 'ptba');
        $writer = $this->ecrivain($chemin);
        $writer->getCurrentSheet()->setName('PTBA');
        $titre = (new Style)->setFontBold()->setBackgroundColor('E3F0E9');
        $composante = (new Style)->setFontBold()->setBackgroundColor('CFE3D8');
        $activite = (new Style)->setFontBold();
        $writer->addRow(Row::fromValues(array_values(ImportPtbaService::COLONNES), $titre));
        $codes = SourceFinancement::pluck('code', 'id');
        $parts = ComposanteFinancement::where('ptba_version_id', $version->id)->orderBy('source_id')->get()->groupBy('ptba_element_id');
        $programmes = ProgrammationFinanciere::where('ptba_version_id', $version->id)->get()->groupBy('ptba_element_id');

        $parcourir = function (array $branches, string $parent) use (&$parcourir, $writer, $composante, $activite, $codes, $parts, $programmes) {
            foreach ($branches as $b) {
                $n = $b['noeud'];
                $estActivite = $b['type'] === 'activite';
                $writer->addRow(Row::fromValues(self::rang([
                    'niveau' => ImportPtbaService::NIVEAUX[$b['type']], 'code' => self::texte($n->code), 'parent' => self::texte($parent), 'libelle' => self::texte($n->libelle),
                    'budget' => self::nombre($estActivite ? $b['figures']['cout'] : $n->budget),
                    'responsable' => $estActivite ? (string) $n->responsable?->email : '',
                    'debut' => (string) $n->date_debut?->format('d/m/Y'), 'fin' => (string) $n->date_fin?->format('d/m/Y'),
                    'description' => $estActivite ? self::texte($n->description) : '',
                ] + ($estActivite ? ($programmes[$n->ptba_element_id] ?? collect())->mapWithKeys(fn ($p) => ['m'.$p->mois => self::nombre((string) $p->montant)])->all() : [])),
                    $estActivite ? $activite : $composante));
                foreach ($parts[$n->ptba_element_id] ?? [] as $p) {
                    $writer->addRow(Row::fromValues(self::rang(['niveau' => ImportPtbaService::NIVEAUX['part'], 'parent' => self::texte($n->code), 'source' => $codes[$p->source_id] ?? '',
                        'montant' => self::nombre((string) $p->montant)])));
                }
                foreach ($b['resultats'] as $r) {
                    $writer->addRow(Row::fromValues(self::rang(['niveau' => 'Résultat attendu', 'parent' => self::texte($n->code), 'libelle' => self::texte($r['libelle']),
                        'unite' => self::texte($r['unite']), 'cible' => self::nombre($r['cible'])])));
                }
                foreach ($b['lignes'] as $l) {
                    foreach ($l['credits'] as $c) {
                        $writer->addRow(Row::fromValues(self::rang(['niveau' => 'Ligne budgétaire', 'code' => self::texte($l['code']), 'parent' => self::texte($n->code), 'libelle' => self::texte($l['libelle']),
                            'budget' => self::nombre($l['cout']), 'source' => $c['source'], 'montant' => self::nombre($c['montant'])])));
                    }
                }
                foreach ($b['executions'] as $x) {
                    if (! $x['annule']) {
                        $writer->addRow(Row::fromValues(self::rang(['niveau' => $x['nature'], 'code' => $x['reference'], 'parent' => self::texte($n->code), 'libelle' => self::texte($x['titre']), 'budget' => self::nombre($x['base'])])));
                    }
                }
                $parcourir($b['enfants'], $n->code);
            }
        };
        $parcourir($arbre['racines'], '');

        $feuille = $writer->addNewSheetAndMakeItCurrent();
        $feuille->setName('Exécution');
        $writer->addRow(Row::fromValues([$ptba->code.' — '.$ptba->intitule.' · exercice '.$ptba->exercice->annee], $activite));
        $writer->addRow(Row::fromValues(['Niveau', 'Code', '', 'Intitulé', 'Budget', 'TDR et marchés', 'Engagé', 'Mandaté', 'Décaissé', 'Taux de décaissement', 'Résultats (atteinte)'], $titre));
        $rangs = function (array $branches, int $profondeur) use (&$rangs, $writer, $composante) {
            foreach ($branches as $b) {
                $f = $b['figures'];
                $writer->addRow(Row::fromValues([str_repeat('   ', $profondeur).ImportPtbaService::NIVEAUX[$b['type']], self::texte($b['noeud']->code), '', self::texte($b['noeud']->libelle),
                    self::nombre($b['type'] === 'composante' ? ($b['noeud']->budget ?? $f['cout']) : $f['cout']), self::nombre($f['elements']), self::nombre($f['engage']), self::nombre($f['mandate']), self::nombre($f['paye']),
                    Argent::formatTaux(Argent::taux($f['paye'], $f['ouvert'])), $b['taux_resultats'] === null ? '' : Argent::formatTaux($b['taux_resultats'])],
                    $b['type'] === 'composante' ? $composante : null));
                $rangs($b['enfants'], $profondeur + 1);
            }
        };
        $rangs($arbre['racines'], 0);
        $t = $arbre['total'];
        $writer->addRow(Row::fromValues(['TOTAL', '', '', '', self::nombre($t['cout']), self::nombre($t['elements']), self::nombre($t['engage']), self::nombre($t['mandate']), self::nombre($t['paye']),
            Argent::formatTaux(Argent::taux($t['paye'], $t['ouvert'])), ''], $titre));
        $this->aide($writer);
        $writer->close();

        return $chemin;
    }
}
