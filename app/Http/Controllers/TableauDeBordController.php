<?php

namespace App\Http\Controllers;

use App\Models as M;
use App\Services\Ptba\EcartsService;
use App\Services\Ptba\SuiviPhysiqueService;
use App\Services\Reporting\SituationService;
use App\Support\Argent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TableauDeBordController extends Controller
{
    public function index(Request $request, SituationService $situation, SuiviPhysiqueService $suivi)
    {
        if ($request->query('exercice_actif')) {
            $exercice = M\Exercice::findOrFail((int) $request->query('exercice_actif'));
            $request->session()->put('exercice_actif', $exercice->id);

            return redirect()->route('tableau-de-bord');
        }
        $u = $request->user();
        $donnees = ['financier' => $u->peut('reporting.consulter')];
        if (! $donnees['financier']) {
            return view('tableau-de-bord', $donnees);
        }

        $filtres = $situation->filtres($request, self::exerciceActif()?->id);
        $lignes = $situation->lignes($filtres);
        $lignesPtba = $lignes->where('rattachement', 'ptba');
        $totaux = $situation->totaux($lignes);
        // Les taux d'exécution des PTBA n'incluent jamais le hors PTBA.
        $totauxPtba = $situation->totaux($lignesPtba);
        $totauxHors = $situation->totaux($lignes->where('rattachement', 'hors_ptba'));

        $ptbas = M\Ptba::when($filtres['exercice_id'], fn ($q, $v) => $q->where('exercice_id', $v))
            ->when($filtres['direction_id'], fn ($q, $v) => $q->where('direction_id', $v))
            ->when($filtres['ptba_id'], fn ($q, $v) => $q->where('id', $v))
            ->when(isset($filtres['directions']), fn ($q) => $q->whereIn('direction_id', $filtres['directions'] ?: [0]))->get();
        $activites = collect();
        foreach ($ptbas->whereNotNull('version_en_vigueur_id') as $p) {
            $activites = $activites->concat($suivi->activites($p->versionEnVigueur)->map(fn ($a) => $a + ['ptba' => $p]));
        }

        // Activités dont l'avancement financier s'écarte du physique d'au moins le seuil d'alerte.
        $ecarts = app(EcartsService::class);
        $alertesEcarts = collect();
        foreach ($ptbas->whereNotNull('version_en_vigueur_id') as $p) {
            foreach ($ecarts->construire($p)['lignes'] as $l) {
                if ($l['type'] === 'activite' && $l['alerte']) {
                    $alertesEcarts->push($l + ['ptba' => $p]);
                }
            }
        }

        $mensuel = $situation->mensuel($filtres);
        $directions = $situation->parDimension($lignesPtba, 'direction');
        $sources = $situation->parDimension($lignes, 'source');
        $typesSources = M\SourceFinancement::pluck('type', 'id');
        $etatPartenaires = [
            'État' => Argent::somme($lignes->filter(fn ($l) => $typesSources[$l['source_id']] === 'etat')->pluck('credit')),
            'Partenaires et autres' => Argent::somme($lignes->filter(fn ($l) => $typesSources[$l['source_id']] !== 'etat')->pluck('credit')),
        ];
        $portee = fn (string $permission) => function ($q) use ($u, $permission, $filtres) {
            $d = $u->directionsPour($permission);
            $q->when($d !== null, fn ($q) => $q->whereIn('direction_id', $d))->when($filtres['exercice_id'], fn ($q, $v) => $q->where('exercice_id', $v));
        };
        // Saisies en attente que l'utilisateur peut valider (jamais les siennes).
        $aValider = $u->peut('depenses.valider') ? M\Evenement::with(['operation', 'phase'])->where('statut', 'en_attente')->where('saisi_par', '!=', $u->id)
            ->whereIn('operation_id', M\Operation::where($portee('depenses.valider'))->select('id'))->oldest('id')->get() : collect();
        $recentes = $u->peut('engagements.consulter') ? M\Operation::where($portee('engagements.consulter'))->latest('updated_at')->limit(6)->get() : collect();

        // Segments cliquables : chacun ouvre la situation filtrée sur ce segment.
        $vers = fn (array $extra) => route('situation', SituationService::url($filtres, $extra));
        $parFiltre = fn ($groupes, string $par) => $groupes->map(fn ($g) => $g['filtre'] ? $vers($g['filtre'] + ['par' => $par]) : null)->all();
        $annee = $filtres['exercice_id'] ? M\Exercice::find($filtres['exercice_id'])?->annee : null;
        $liensMois = $annee ? array_map(fn ($m) => $vers(['date_du' => sprintf('%04d-%02d-01', $annee, $m), 'date_au' => date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $annee, $m))), 'par' => 'ligne']), range(1, 12)) : [];
        $classement = $directions->sortByDesc(fn ($d) => (float) ($d['totaux']['taux_engagement'] ?? 0))->values();

        return view('tableau-de-bord', $donnees + [
            'filtres' => $filtres, 'totaux' => $totaux, 'totauxPtba' => $totauxPtba, 'totauxHors' => $totauxHors, 'ptbas' => $ptbas,
            'tauxPhysique' => $suivi->tauxGlobal($activites), 'retards' => $activites->where('en_retard', true)->values(),
            'aValider' => $aValider, 'recentes' => $recentes, 'alertesEcarts' => $alertesEcarts->sortByDesc(fn ($l) => abs((float) $l['ecart']))->values(),
            'graphiques' => [
                'Évolution mensuelle' => ['type' => 'line', 'labels' => ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'], 'unite' => ' FCFA',
                    'liens' => $liensMois, 'series' => [['nom' => 'Engagements', 'valeurs' => array_values($mensuel['engage'])], ['nom' => 'Ordonnancements', 'valeurs' => array_values($mensuel['mandate'])], ['nom' => 'Décaissements', 'valeurs' => array_values($mensuel['paye'])]]],
                'Prévisionnel et réalisé par direction' => ['type' => 'bar', 'labels' => $directions->pluck('libelle')->map(fn ($l) => Str::limit($l, 28))->all(), 'unite' => ' FCFA', 'liens' => $parFiltre($directions, 'activite'),
                    'series' => [['nom' => 'Crédits', 'valeurs' => $directions->pluck('totaux.credit')->all()], ['nom' => 'Engagé', 'valeurs' => $directions->pluck('totaux.engage')->all()], ['nom' => 'Décaissé', 'valeurs' => $directions->pluck('totaux.paye')->all()]]],
                'Répartition par source' => ['type' => 'doughnut', 'labels' => $sources->pluck('libelle')->all(), 'unite' => ' FCFA', 'liens' => $parFiltre($sources, 'activite'), 'series' => [['nom' => '', 'valeurs' => $sources->pluck('totaux.credit')->all()]]],
                'État et partenaires' => ['type' => 'doughnut', 'labels' => array_keys($etatPartenaires), 'unite' => ' FCFA', 'series' => [['nom' => '', 'valeurs' => array_values($etatPartenaires)]]],
                'Classement des directions (taux d\'engagement)' => ['type' => 'bar', 'horizontal' => true, 'unite' => ' %', 'liens' => $parFiltre($classement, 'activite'),
                    'labels' => $classement->pluck('libelle')->map(fn ($l) => Str::limit($l, 28))->all(),
                    'series' => [['nom' => 'Taux d\'engagement', 'valeurs' => $classement->map(fn ($d) => $d['totaux']['taux_engagement'] ?? '0')->all()]]],
                'PTBA et hors PTBA' => ['type' => 'bar', 'liensSeries' => [$vers(['rattachement' => 'ptba', 'par' => 'ptba']), $vers(['rattachement' => 'hors_ptba', 'par' => 'ligne'])], 'labels' => ['Crédits', 'Engagé', 'Décaissé'], 'unite' => ' FCFA',
                    'series' => [['nom' => 'PTBA', 'valeurs' => [$totauxPtba['credit'], $totauxPtba['engage'], $totauxPtba['paye']]], ['nom' => 'Hors PTBA', 'valeurs' => [$totauxHors['credit'], $totauxHors['engage'], $totauxHors['paye']]]]],
            ],
        ] + ReportingController::listesFiltres());
    }
}
