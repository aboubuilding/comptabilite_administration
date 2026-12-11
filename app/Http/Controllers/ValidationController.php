<?php

namespace App\Http\Controllers;

use App\Models as M;
use App\Services\Execution\DepenseService;
use App\Support\Argent;
use App\Support\RegleMetier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** File des saisies en attente de validation : décision une à une ou par lot. */
class ValidationController extends Controller
{
    public function __construct(private readonly DepenseService $service) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $directions = $u->directionsPour('depenses.valider');
        $attente = M\Evenement::with(['operation', 'phase', 'saisisseur', 'source', 'devise'])->where('statut', 'en_attente')
            ->whereIn('operation_id', M\Operation::query()->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions ?: [0]))->select('id'))
            ->oldest('id')->get();
        // Une saisie répartie entre plusieurs sources forme une seule ligne à décider.
        $attente = $attente->groupBy(fn ($e) => $e->groupe ?? 'e'.$e->id)->map(function ($membres) {
            $premier = $membres->sortBy('rang')->first();
            $premier->total = Argent::somme($membres->pluck('montant'));
            $premier->total_devise = Argent::somme($membres->pluck('montant_devise'));
            $premier->codes = $membres->pluck('source.code')->sort()->implode(', ');

            return $premier;
        })->values();

        return view('validations.index', [
            'aValider' => $attente->where('saisi_par', '!=', $u->id)->values(),
            'miennes' => $attente->where('saisi_par', $u->id)->values(),
        ]);
    }

    /** Valide ou rejette plusieurs saisies : chacune dans sa propre transaction, avec ses propres contrôles. */
    public function lot(Request $request)
    {
        $d = $request->validate([
            'action' => ['required', Rule::in(['valider', 'rejeter'])],
            'ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer'],
            'motif' => ['nullable', 'string', 'max:255'],
        ]);
        RegleMetier::si($d['action'] === 'rejeter' && mb_strlen(trim((string) ($d['motif'] ?? ''))) < 5, 'Un motif de rejet (5 caractères au moins) est obligatoire.');
        $faits = 0;
        $refus = [];
        foreach (array_unique($d['ids']) as $id) {
            $evenement = M\Evenement::with('operation')->find($id);
            if (! $evenement) {
                $refus[] = "Saisie n° $id : introuvable.";

                continue;
            }
            try {
                $d['action'] === 'valider' ? $this->service->valider($evenement, $request->user()) : $this->service->rejeter($evenement, $request->user(), trim($d['motif']));
                $faits++;
            } catch (RegleMetier|AuthorizationException $e) {
                $refus[] = $evenement->operation->reference.' : '.$e->getMessage();
            }
        }
        $verbe = $d['action'] === 'valider' ? 'validée(s)' : 'rejetée(s)';
        RegleMetier::si($faits === 0, 'Aucune saisie '.$verbe.'. '.implode(' ', $refus));

        return $this->succes($faits.' saisie(s) '.$verbe.'.'.($refus ? ' Refusée(s) : '.implode(' ', $refus) : ''), route('validations.index'));
    }
}
