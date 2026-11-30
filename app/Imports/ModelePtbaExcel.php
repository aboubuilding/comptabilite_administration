<?php

namespace App\Imports;

use App\Models\Ptba;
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
        foreach ([1 => 18, 2 => 12, 3 => 12, 4 => 60, 5 => 18, 6 => 10, 7 => 20, 8 => 14, 9 => 12, 10 => 28, 11 => 12, 12 => 12] as $colonne => $largeur) {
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
            'Activité : code, intitulé, « Code parent » = composante ; responsable, début et fin facultatifs.',
            'Résultat attendu : « Code parent » = activité, intitulé, unité, cible.',
            'Ligne budgétaire : code, « Code parent » = activité, intitulé, source, montant financé. Une ligne par source. « Budget » = coût prévu (vide : somme des financements).',
            'TDR : « Code parent » = activité, intitulé, budget = montant. Le code est attribué par l\'application.',
            'Marché : présenté à titre d\'information ; il n\'est pas importé (titulaire et passation se saisissent dans l\'application).',
            'Le budget des activités d\'une composante, et le total de ses TDR et marchés, ne peuvent pas dépasser son budget.',
        ] as $ligne) {
            $writer->addRow(Row::fromValues([$ligne]));
        }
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

        $parcourir = function (array $branches, string $parent) use (&$parcourir, $writer, $composante, $activite) {
            foreach ($branches as $b) {
                $n = $b['noeud'];
                $estActivite = $b['type'] === 'activite';
                $writer->addRow(Row::fromValues(self::rang([
                    'niveau' => ImportPtbaService::NIVEAUX[$b['type']], 'code' => self::texte($n->code), 'parent' => self::texte($parent), 'libelle' => self::texte($n->libelle),
                    'budget' => self::nombre($estActivite ? $b['figures']['cout'] : $n->budget),
                    'responsable' => $estActivite ? (string) $n->responsable?->email : '',
                    'debut' => (string) $n->date_debut?->format('d/m/Y'), 'fin' => (string) $n->date_fin?->format('d/m/Y'),
                ]), $estActivite ? $activite : $composante));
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
