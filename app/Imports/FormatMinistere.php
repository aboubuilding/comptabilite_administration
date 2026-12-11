<?php

namespace App\Imports;

use App\Models\ElementVersion;
use App\Models\Ptba;
use App\Models\SourceFinancement;
use App\Support\Argent;
use Illuminate\Support\Collection;

/**
 * Lecture du PTBA au format du ministère (modèle « ptba.xlsx ») :
 * en-tête « Code | Libellés | Poids | Budget prévisionnel | Financement (une colonne par source) | Résultats |
 * Indicateur de mesure | Unité | Valeur cible | Période de réalisation (12 mois) | Acteurs », puis des lignes
 * « Composante 2 : … », « Résultat 2.1 … » et « Activité 2.1.1 : … », jusqu'à « Total général ».
 *
 * Chaque ligne est traduite dans le format détaillé de l'import (ImportPtbaService::COLONNES), qui applique
 * ensuite tous ses contrôles et règles métier :
 * - « Résultat » devient une sous-composante de la composante (code « R<numéro> ») et reçoit ses activités ; une
 *   activité déjà placée directement dans la composante (import antérieur) y reste, un import ne déplace rien ;
 * - une activité donne une ligne budgétaire « L<numéro> » avec un crédit par source non nulle ;
 * - chaque indicateur (une ligne de texte de la cellule) devient un résultat attendu chiffré ;
 * - les mois cochés donnent le début et la fin de l'activité ; résultats et acteurs vont dans sa description.
 */
class FormatMinistere
{
    public const FORMAT = 'ministere';

    /** Repère l'en-tête du format ministère dans les premières lignes ; null si le classeur n'y ressemble pas. */
    public static function reconnaitre(array $lignes): ?array
    {
        foreach (array_slice($lignes, 0, 40, true) as $numero => $valeurs) {
            $cles = array_map(fn ($v) => ImportPtbaService::cle((string) $v), $valeurs);
            $trouver = function (string ...$prefixes) use ($cles): ?int {
                foreach ($cles as $i => $c) {
                    foreach ($prefixes as $p) {
                        if ($c !== '' && str_starts_with($c, $p)) {
                            return $i;
                        }
                    }
                }

                return null;
            };
            $libelle = $trouver('libelle');
            $financement = $trouver('financement');
            if ($libelle === null || $financement === null) {
                continue;
            }
            $sous = $lignes[$numero + 1] ?? [];
            // Une rubrique fusionnée s'étend jusqu'à la rubrique suivante de l'en-tête.
            $etendue = function (?int $debut) use ($cles, $sous): array {
                if ($debut === null) {
                    return [];
                }
                $colonnes = [];
                for ($i = $debut; $i < max(count($cles), count($sous)); $i++) {
                    if ($i > $debut && ($cles[$i] ?? '') !== '') {
                        break;
                    }
                    if (trim((string) ($sous[$i] ?? '')) !== '') {
                        $colonnes[$i] = trim((string) $sous[$i]);
                    }
                }

                return $colonnes;
            };
            $sources = $etendue($financement);
            if ($sources === []) {
                continue;
            }
            $periode = $trouver('periode');

            return [
                'entete' => $numero,
                'code' => array_search('code', $cles, true) === false ? null : array_search('code', $cles, true),
                'libelle' => $libelle,
                'budget' => $trouver('budget'),
                'sources' => $sources,
                'resultats' => $trouver('resultat'),
                'indicateur' => $trouver('indicateur'),
                'unite' => $trouver('unite'),
                'cible' => $trouver('valeurcible', 'cible'),
                'mois' => $periode === null ? [] : range($periode, $periode + 11),
                'acteurs' => $etendue($trouver('acteur')),
            ];
        }

        return null;
    }

    /**
     * @param  array<int, list<string>>  $lignes  valeurs par numéro de ligne Excel
     * @return array{rangs: list<array{numero: int, valeurs: array<string, string>}>, controles: list<string>}
     */
    public function convertir(array $lignes, array $carte, Ptba $ptba, Collection $sources): array
    {
        $rangs = [];
        $controles = [];
        $correspondance = collect($carte['sources'])->map(fn ($entete) => self::source($entete, $sources));
        $annee = (int) $ptba->date_debut->format('Y');
        $composante = '';
        $sousComposante = '';
        $enAttente = null; // sous-composante écrite à sa première activité
        $placees = $this->placesActuelles($ptba);
        $ecrireEnAttente = function () use (&$enAttente, &$rangs) {
            if ($enAttente !== null && ! $enAttente['ecartee']) {
                $rangs[] = $enAttente['rang'];
            }
            $enAttente = null;
        };
        $totalActivites = '0.00';
        $totalFichier = null;

        foreach ($lignes as $numero => $v) {
            if ($numero <= $carte['entete'] + 1) {
                if (preg_match('/(?:budget\s+annuel|ptba)\D{0,6}(20\d\d)/iu', implode(' ', $v), $m) && (int) $m[1] !== $annee) {
                    $controles[] = "Le fichier indique l'année {$m[1]} alors que le PTBA destinataire porte sur $annee.";
                }

                continue;
            }
            $cel = fn (?int $i) => $i === null ? '' : trim((string) ($v[$i] ?? ''));
            $texte = $cel($carte['libelle']);
            $codeSaisi = $cel($carte['code']);
            if (str_starts_with(ImportPtbaService::cle($codeSaisi.$texte), 'total')) {
                $totalFichier = Argent::normaliser($cel($carte['budget']));
                break;
            }
            $montants = [];
            foreach ($carte['sources'] as $i => $entete) {
                if ($cel($i) !== '') {
                    $montants[$i] = $cel($i);
                }
            }
            [$niveau, $numeroElement, $intitule] = self::lireLibelle($texte);

            if ($niveau !== 'activite' && $niveau !== null) {
                $ecrireEnAttente();
                $sousComposante = '';
            }
            if ($niveau === 'composante') {
                $composante = $codeSaisi !== '' ? $codeSaisi : 'C'.($numeroElement ?? $numero);
                $rangs[] = ['numero' => $numero, 'valeurs' => ['niveau' => 'Composante', 'code' => $composante, 'libelle' => $intitule]];
            } elseif ($niveau === 'resultat') {
                $sousComposante = $codeSaisi !== '' ? $codeSaisi : 'R'.($numeroElement ?? $numero);
                $enAttente = ['ecartee' => false, 'rang' => ['numero' => $numero,
                    'valeurs' => ['niveau' => 'Composante', 'code' => $sousComposante, 'parent' => $composante, 'libelle' => mb_substr($intitule, 0, 255)]]];
            } elseif ($niveau === 'activite') {
                $code = $codeSaisi !== '' ? $codeSaisi : 'A'.($numeroElement ?? $numero);
                $parent = $sousComposante !== '' ? $sousComposante : $composante;
                if ($sousComposante !== '' && ($placees[$code] ?? null) === $composante) {
                    $parent = $composante;
                    if ($enAttente !== null) {
                        $enAttente['ecartee'] = true;
                    }
                } elseif ($enAttente !== null) {
                    $enAttente['ecartee'] = false;
                    $ecrireEnAttente();
                }
                $anomalies = [];
                $credits = [];
                foreach ($montants as $i => $brut) {
                    $montant = Argent::normaliser($brut);
                    if ($montant === null || Argent::cmp($montant, '0') < 0) {
                        $anomalies[] = 'Financement « '.$carte['sources'][$i].' » : « '.$brut.' » n\'est pas un montant.';
                    } elseif (Argent::positif($montant)) {
                        if ($correspondance[$i] === null) {
                            $anomalies[] = 'Aucune source de financement active ne correspond à la colonne « '.$carte['sources'][$i].' » (code ou libellé) : créez-la ou renommez la colonne.';
                        } else {
                            $credits[$correspondance[$i]->code] = Argent::plus($credits[$correspondance[$i]->code] ?? '0', $montant);
                        }
                    }
                }
                $cout = Argent::somme($credits);
                $totalActivites = Argent::plus($totalActivites, $cout);
                $prevu = Argent::normaliser($cel($carte['budget']));
                if ($prevu !== null && $anomalies === [] && ! Argent::egal($prevu, $cout)) {
                    $anomalies[] = 'Budget prévisionnel ('.Argent::format($prevu).') différent de la somme des financements ('.Argent::format($cout).').';
                }
                [$debut, $fin] = $this->periode(array_map($cel, $carte['mois']), $annee);
                $rangs[] = ['numero' => $numero, 'valeurs' => ['niveau' => 'Activité', 'code' => $code, 'parent' => $parent, 'libelle' => $intitule,
                    'debut' => $debut, 'fin' => $fin, 'description' => $this->description($cel($carte['resultats']), $carte['acteurs'], $cel), 'anomalie' => implode(' ', $anomalies)]];
                foreach ($credits as $source => $montant) {
                    $rangs[] = ['numero' => $numero, 'valeurs' => ['niveau' => 'Ligne budgétaire', 'code' => 'L'.(str_starts_with($code, 'A') ? substr($code, 1) : '-'.$code),
                        'parent' => $code, 'libelle' => $intitule, 'budget' => $cout, 'source' => $source, 'montant' => $montant]];
                }
                foreach ($this->indicateurs($cel($carte['resultats']), $cel($carte['indicateur']), $cel($carte['unite']), $cel($carte['cible'])) as $r) {
                    $rangs[] = ['numero' => $numero, 'valeurs' => ['niveau' => 'Résultat attendu', 'parent' => $code] + $r];
                }
            } elseif ($niveau === null && collect($montants)->contains(fn ($m) => Argent::normaliser($m) === null || Argent::positif(Argent::normaliser($m)))) {
                // Aucun montant ne doit être ignoré en silence.
                $rangs[] = ['numero' => $numero, 'valeurs' => ['niveau' => 'Activité', 'libelle' => $texte,
                    'anomalie' => 'Ligne financée non reconnue : commencez l\'intitulé par « Composante », « Résultat » ou « Activité ».']];
            }
        }

        $ecrireEnAttente();
        if ($totalFichier !== null && ! Argent::egal($totalFichier, $totalActivites)) {
            $controles[] = 'Total général du fichier ('.Argent::format($totalFichier).') différent de la somme des activités lues ('.Argent::format($totalActivites).').';
        }

        return ['rangs' => $rangs, 'controles' => array_values(array_unique($controles))];
    }

    /** @return array<string, string> code de chaque élément du PTBA => code de son parent actuel */
    private function placesActuelles(Ptba $ptba): array
    {
        $noeuds = ElementVersion::where('ptba_version_id', $ptba->versionCourante()->id)->get();
        $codes = $noeuds->pluck('code', 'ptba_element_id');

        return $noeuds->mapWithKeys(fn ($n) => [$n->code => (string) ($codes[$n->parent_element_id] ?? '')])->all();
    }

    /** « Activité 2.1.1 : Création… » → ['activite', '2.1.1', 'Création…'] */
    public static function lireLibelle(string $texte): array
    {
        if (! preg_match('/^\s*(composante|r[ée]sultat|activit[ée])\s*(?:n\s*°\s*)?([0-9]+(?:\.[0-9]+)*)?\.?\s*[:\-–]?\s*(.*)$/isu', $texte, $m)) {
            return [null, null, $texte];
        }
        $niveau = match (ImportPtbaService::cle($m[1])) {
            'composante' => 'composante',
            'activite' => 'activite',
            default => 'resultat',
        };
        $intitule = trim(preg_replace('/\s+/u', ' ', $m[3]));

        return [$niveau, $m[2] !== '' ? $m[2] : null, $intitule !== '' ? $intitule : trim($texte)];
    }

    /** Colonne « PNUD (Don) » → source PNUD : code puis libellé, avec puis sans la précision entre parenthèses. */
    public static function source(string $entete, Collection $sources): ?SourceFinancement
    {
        foreach ([$entete, preg_replace('/\(.*?\)/u', '', $entete)] as $essai) {
            $c = ImportPtbaService::cle($essai);
            if ($c === '') {
                continue;
            }
            $trouvee = $sources->first(fn ($s) => ImportPtbaService::cle($s->code) === $c) ?? $sources->first(fn ($s) => ImportPtbaService::cle($s->libelle) === $c);
            if ($trouvee) {
                return $trouvee;
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string} premier et dernier jour des mois cochés (jj/mm/aaaa), vides sinon */
    private function periode(array $mois, int $annee): array
    {
        $coches = array_keys(array_filter(array_values($mois), fn ($v) => $v !== '' && $v !== '0'));
        if ($coches === []) {
            return ['', ''];
        }
        $debut = new \DateTimeImmutable(sprintf('%d-%02d-01', $annee, min($coches) + 1));
        $fin = (new \DateTimeImmutable(sprintf('%d-%02d-01', $annee, max($coches) + 1)))->modify('last day of this month');

        return [$debut->format('d/m/Y'), $fin->format('d/m/Y')];
    }

    private function description(string $resultats, array $acteurs, callable $cel): string
    {
        $parties = $resultats !== '' ? ['Résultats : '.$resultats] : [];
        foreach ($acteurs as $i => $intitule) {
            if ($cel($i) !== '') {
                $parties[] = $intitule.' : '.$cel($i);
            }
        }

        return implode("\n", $parties);
    }

    /** Une cellule peut porter plusieurs indicateurs, un par ligne, avec leurs unités et cibles dans le même ordre. */
    private function indicateurs(string $resultats, string $indicateurs, string $unites, string $cibles): array
    {
        $decouper = fn (string $s) => array_values(array_filter(array_map('trim', preg_split('/\R/u', $s)), fn ($l) => $l !== ''));
        [$i, $u, $c] = [$decouper($indicateurs), $decouper($unites), $decouper($cibles)];
        if ($i === [] && $c !== []) {
            $i = [$resultats !== '' ? $resultats : 'Résultat'];
        }
        $liste = [];
        foreach ($i as $k => $libelle) {
            $liste[] = ['libelle' => mb_substr($libelle, 0, 255), 'unite' => $u[$k] ?? (count($u) === 1 ? $u[0] : ''), 'cible' => $c[$k] ?? ''];
        }

        return $liste;
    }
}
