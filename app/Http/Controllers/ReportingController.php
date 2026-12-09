<?php

namespace App\Http\Controllers;

use App\Exports\EtatExporter;
use App\Models as M;
use App\Services\Reporting\EtatsService;
use App\Services\Reporting\SituationService;
use App\Services\Reporting\SuiviService;
use App\Support\Argent;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\Request;

class ReportingController extends Controller
{
    public function __construct(private readonly SituationService $situation) {}

    public static function listesFiltres(): array
    {
        return [
            'exercices' => M\Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'directions' => M\Direction::orderBy('code')->pluck('libelle', 'id'),
            'ptbas' => M\Ptba::orderBy('code')->pluck('code', 'id'),
            'sources' => M\SourceFinancement::orderBy('code')->pluck('code', 'id'),
            'bailleurs' => M\Bailleur::orderBy('sigle')->pluck('sigle', 'id'),
        ];
    }

    public function situation(Request $request)
    {
        $filtres = $this->situation->filtres($request, self::exerciceActif()?->id);
        $par = array_key_exists($request->query('par'), SituationService::DIMENSIONS) ? $request->query('par') : 'ptba';
        $lignes = $this->situation->lignes($filtres);

        return view('reporting.situation', [
            'filtres' => $filtres, 'par' => $par, 'totaux' => $this->situation->totaux($lignes),
            'groupes' => $this->situation->parDimension($lignes, $par),
        ] + self::listesFiltres());
    }

    /** Suivi par activité, avec les montants de chaque source de financement. */
    public function croise(Request $request, SuiviService $suivi)
    {
        $filtres = $this->situation->filtres($request, self::exerciceActif()?->id);

        return view('reporting.croise', ['filtres' => $filtres, 'croise' => $suivi->croise($this->situation->lignes($filtres))] + self::listesFiltres());
    }

    /** Consolidation PTBA → composante → activité. */
    public function consolidation(Request $request, SuiviService $suivi)
    {
        $filtres = $this->situation->filtres($request, self::exerciceActif()?->id);
        $lignes = $this->situation->lignes($filtres);

        return view('reporting.consolidation', [
            'filtres' => $filtres, 'arbre' => SuiviService::aplatir($suivi->arbre($lignes)), 'totaux' => $this->situation->totaux($lignes),
        ] + self::listesFiltres());
    }

    /** Détail d'un montant : les saisies (ou les crédits) qui le composent, sous les mêmes filtres que la situation. */
    public function detail(Request $request, SuiviService $suivi)
    {
        $filtres = $this->situation->filtres($request, self::exerciceActif()?->id);
        abort_unless($filtres['mesure'], 404);

        return view('reporting.detail', ['filtres' => $filtres, 'detail' => $suivi->detail($filtres['mesure'], $filtres), 'contexte' => app(EtatsService::class)->contexte($filtres)]);
    }

    public function financements(Request $request)
    {
        Droits::exiger($request->user(), 'financements.consulter');
        $filtres = $this->situation->filtres($request, self::exerciceActif()?->id);
        unset($filtres['directions']);
        if (($d = $request->user()->directionsPour('financements.consulter')) !== null) {
            $filtres['directions'] = $d;
        }
        $lignes = $this->situation->lignes($filtres);
        $mobilisations = M\Mobilisation::where('statut', 'valide')
            ->when($filtres['exercice_id'], fn ($q, $v) => $q->where('exercice_id', $v))
            ->when($filtres['ptba_id'], fn ($q, $v) => $q->where('ptba_id', $v))
            ->when(isset($filtres['directions']), fn ($q) => $q->whereIn('ptba_id', M\Ptba::whereIn('direction_id', $filtres['directions'] ?: [0])->pluck('id')))
            ->get()->groupBy('source_id')->map(fn ($g) => Argent::somme($g->pluck('montant')));
        $sources = M\SourceFinancement::with('bailleur')->orderBy('code')->get();
        $parSource = $lignes->groupBy('source_id');
        $total = $this->situation->totaux($lignes);

        return view('reporting.financements', [
            'filtres' => $filtres, 'total' => $total, 'mobilisations' => $mobilisations,
            'totalMobilise' => Argent::somme($mobilisations->values()),
            'rangs' => $sources->map(fn ($s) => ['source' => $s, 'totaux' => $this->situation->totaux($parSource->get($s->id, collect())), 'mobilise' => $mobilisations[$s->id] ?? '0.00'])
                ->filter(fn ($r) => Argent::positif($r['totaux']['credit']) || Argent::positif($r['mobilise']))->values(),
        ] + self::listesFiltres());
    }

    public function etats(Request $request)
    {
        return view('etats.index', [
            'catalogue' => collect(EtatsService::CATALOGUE)->filter(fn ($e) => empty($e[3]) && $request->user()->peut($e[1])),
            'themes' => EtatsService::THEMES,
        ] + self::listesFiltres());
    }

    public function etat(Request $request, string $etat, EtatsService $service, EtatExporter $exporter)
    {
        abort_unless(isset(EtatsService::CATALOGUE[$etat]), 404);
        [, $permission, $exigePtba] = EtatsService::CATALOGUE[$etat];
        Droits::exiger($request->user(), $permission);
        $filtres = $this->situation->filtres($request, self::exerciceActif()?->id);
        // La portée par direction de la permission de l'état prime sur celle du reporting.
        if (($d = $request->user()->directionsPour($permission)) !== null) {
            $filtres['directions'] = isset($filtres['directions']) ? array_values(array_intersect($filtres['directions'], $d)) : $d;
        }
        if ($exigePtba) {
            RegleMetier::si(! $filtres['ptba_id'], 'Choisissez un PTBA pour cet état.');
            $ptba = M\Ptba::findOrFail($filtres['ptba_id']);
            Droits::exiger($request->user(), $permission, $ptba->direction_id);
        }
        $document = $service->construire($etat, $filtres);

        $format = $request->query('format');
        if (in_array($format, ['xlsx', 'pdf'], true)) {
            Droits::exiger($request->user(), 'reporting.exporter');
            Journal::tracer('export', null, null, ['etat' => $etat, 'format' => $format, 'filtres' => array_filter($filtres)]);
            $organisation = M\Organisation::findOrFail(Tenant::exiger());

            return $format === 'xlsx' ? $exporter->xlsx($document, $organisation) : $exporter->pdf($document, $organisation);
        }

        return view('etats.show', ['etat' => $document, 'cle' => $etat, 'filtres' => $filtres]);
    }
}
