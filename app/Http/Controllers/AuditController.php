<?php

namespace App\Http\Controllers;

use App\Models as M;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Journal d'audit et reconstitution du parcours complet d'une dépense. */
class AuditController extends Controller
{
    /** Le journal n'a pas de portée globale : le filtre d'organisation est posé ici. */
    private function journal()
    {
        return M\JournalAudit::with('utilisateur')->where('organisation_id', Tenant::exiger());
    }

    public function index(Request $request)
    {
        Gate::authorize('viewAny', M\JournalAudit::class);
        $q = $this->journal()
            ->when($request->query('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->query('action'), fn ($q, $v) => $q->where('action', $v))
            ->when($request->query('objet_type'), fn ($q, $v) => $q->where('objet_type', $v))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('objet_libelle', 'like', "%$s%")->orWhere('motif', 'like', "%$s%")))
            ->when($request->query('date_du'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('date_au'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d));

        return view('audit.index', [
            'entrees' => $q->latest('id')->paginate(40)->withQueryString(),
            'utilisateurs' => M\User::query()->deLOrganisation()->orderBy('name')->pluck('name', 'id'),
            'actions' => $this->journal()->distinct()->orderBy('action')->pluck('action', 'action'),
            'types' => $this->journal()->whereNotNull('objet_type')->distinct()->orderBy('objet_type')->pluck('objet_type', 'objet_type'),
        ]);
    }

    public function parcours(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $engagements = M\Engagement::with(['ptba', 'source'])
            ->when($q !== '', function ($r) use ($q) {
                $mandats = M\Mandatement::where('reference', 'like', "%$q%")->pluck('engagement_id');
                $paiements = M\Mandatement::whereIn('id', M\Decaissement::where('reference', 'like', "%$q%")->orWhere('reference_transaction', 'like', "%$q%")->pluck('mandatement_id'))->pluck('engagement_id');
                $r->where(fn ($r) => $r->where('reference', 'like', "%$q%")->orWhere('objet', 'like', "%$q%")->orWhere('beneficiaire', 'like', "%$q%")->orWhereIn('id', $mandats->merge($paiements)));
            })->latest('id')->paginate(20)->withQueryString();

        return view('audit.parcours', compact('engagements'));
    }

    public function dossier(M\Engagement $engagement)
    {
        $engagement->load(['ptba.direction', 'exercice', 'ligne', 'source', 'direction', 'fournisseur', 'marche.etapes', 'categorie', 'degagements', 'mandatements.decaissements', 'mandatements.facture']);
        // Chemin dans la hiérarchie du PTBA, de l'axe à la ligne.
        $chemin = [];
        if ($engagement->ptba) {
            $noeuds = M\ElementVersion::with('element')->where('ptba_version_id', $engagement->ptba->version_en_vigueur_id)->get()->keyBy('ptba_element_id');
            for ($n = $noeuds->get($engagement->ligne->ptba_element_id); $n; $n = $noeuds->get($n->parent_element_id)) {
                array_unshift($chemin, $n);
            }
        }
        $objets = collect([$engagement])->concat($engagement->degagements)->concat($engagement->mandatements)->concat($engagement->mandatements->flatMap->decaissements);
        $evenements = $this->journal()->where(function ($q) use ($objets) {
            foreach ($objets->groupBy(fn ($o) => class_basename($o)) as $type => $groupe) {
                $q->orWhere(fn ($q) => $q->where('objet_type', $type)->whereIn('objet_id', $groupe->pluck('id')));
            }
        })->orderBy('id')->get();

        return view('audit.dossier', ['e' => $engagement, 'chemin' => $chemin, 'objets' => $objets, 'evenements' => $evenements]);
    }
}
