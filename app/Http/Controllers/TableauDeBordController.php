<?php

namespace App\Http\Controllers;

use App\Models as M;
use App\Services\Execution\MandatementService;
use App\Services\Ptba\SuiviPhysiqueService;
use App\Services\Reporting\SituationService;
use App\Support\Argent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TableauDeBordController extends Controller
{
    public function index(Request $request, SituationService $situation, SuiviPhysiqueService $suivi, MandatementService $mandats)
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
        $aPayer = $u->peut('mandatements.consulter') ? M\Mandatement::with('engagement')->where('statut', 'valide')->whereHas('engagement', $portee('mandatements.consulter'))->get()
            ->map(fn ($m) => ['m' => $m, 'reste' => $mandats->situation($m)['reste_a_payer']])->filter(fn ($x) => Argent::positif($x['reste']))->values() : collect();
        $recentes = $u->peut('engagements.consulter') ? M\Engagement::where($portee('engagements.consulter'))->latest('updated_at')->limit(6)->get() : collect();

        return view('tableau-de-bord', $donnees + [
            'filtres' => $filtres, 'totaux' => $totaux, 'totauxPtba' => $totauxPtba, 'totauxHors' => $totauxHors, 'ptbas' => $ptbas,
            'tauxPhysique' => $suivi->tauxGlobal($activites), 'retards' => $activites->where('en_retard', true)->values(),
            'aPayer' => $aPayer, 'recentes' => $recentes,
            'graphiques' => [
                'Évolution mensuelle' => ['type' => 'line', 'labels' => ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'], 'unite' => ' FCFA',
                    'series' => [['nom' => 'Engagements', 'valeurs' => array_values($mensuel['engage'])], ['nom' => 'Mandats', 'valeurs' => array_values($mensuel['mandate'])], ['nom' => 'Décaissements', 'valeurs' => array_values($mensuel['paye'])]]],
                'Prévisionnel et réalisé par direction' => ['type' => 'bar', 'labels' => $directions->pluck('libelle')->map(fn ($l) => Str::limit($l, 28))->all(), 'unite' => ' FCFA',
                    'series' => [['nom' => 'Crédits', 'valeurs' => $directions->pluck('totaux.credit')->all()], ['nom' => 'Engagé', 'valeurs' => $directions->pluck('totaux.engage')->all()], ['nom' => 'Décaissé', 'valeurs' => $directions->pluck('totaux.paye')->all()]]],
                'Répartition par source' => ['type' => 'doughnut', 'labels' => $sources->pluck('libelle')->all(), 'unite' => ' FCFA', 'series' => [['nom' => '', 'valeurs' => $sources->pluck('totaux.credit')->all()]]],
                'État et partenaires' => ['type' => 'doughnut', 'labels' => array_keys($etatPartenaires), 'unite' => ' FCFA', 'series' => [['nom' => '', 'valeurs' => array_values($etatPartenaires)]]],
                'Classement des directions (taux d\'engagement)' => ['type' => 'bar', 'horizontal' => true, 'unite' => ' %',
                    'labels' => $directions->sortByDesc(fn ($d) => (float) ($d['totaux']['taux_engagement'] ?? 0))->pluck('libelle')->map(fn ($l) => Str::limit($l, 28))->values()->all(),
                    'series' => [['nom' => 'Taux d\'engagement', 'valeurs' => $directions->sortByDesc(fn ($d) => (float) ($d['totaux']['taux_engagement'] ?? 0))->map(fn ($d) => $d['totaux']['taux_engagement'] ?? '0')->values()->all()]]],
                'PTBA et hors PTBA' => ['type' => 'bar', 'labels' => ['Crédits', 'Engagé', 'Décaissé'], 'unite' => ' FCFA',
                    'series' => [['nom' => 'PTBA', 'valeurs' => [$totauxPtba['credit'], $totauxPtba['engage'], $totauxPtba['paye']]], ['nom' => 'Hors PTBA', 'valeurs' => [$totauxHors['credit'], $totauxHors['engage'], $totauxHors['paye']]]]],
            ],
        ] + ReportingController::listesFiltres());
    }
}
