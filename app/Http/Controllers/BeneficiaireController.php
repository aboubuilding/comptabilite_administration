<?php

namespace App\Http\Controllers;

use App\Models\Beneficiaire;
use App\Models\Direction;
use App\Models\Exercice;
use App\Models\Ptba;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;
use Illuminate\Http\Request;

/** Fiche bénéficiaire : historique et état des paiements. */
class BeneficiaireController extends Controller
{
    public function show(Request $request, Beneficiaire $beneficiaire)
    {
        $u = $request->user();
        $voirExecution = $u->peut('engagements.consulter');
        $portee = $u->directionsPour('engagements.consulter');
        $depenses = $voirExecution ? $beneficiaire->operations()->with(['ptba', 'exercice', 'direction'])
            ->when($request->query('exercice_id'), fn ($q, $v) => $q->where('exercice_id', $v))
            ->when($request->query('direction_id'), fn ($q, $v) => $q->where('direction_id', $v))
            ->when($request->query('ptba_id'), fn ($q, $v) => $q->where('ptba_id', $v))
            ->when($portee !== null, fn ($q) => $q->whereIn('direction_id', $portee))
            ->latest('id')->get() : collect();
        $montants = app(CreditRepositoryInterface::class)->parOperation($depenses->pluck('id')->all());
        $engage = Argent::somme(array_column($montants, 'engage'));
        $paye = Argent::somme(array_column($montants, 'paye'));

        return view('beneficiaires.show', [
            'beneficiaire' => $beneficiaire, 'depenses' => $depenses, 'montants' => $montants,
            'engage' => $engage, 'paye' => $paye, 'reste' => Argent::moins($engage, $paye),
            'exercices' => Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'directions' => Direction::orderBy('code')->pluck('libelle', 'id'),
            'ptbas' => Ptba::orderBy('code')->pluck('code', 'id'),
            'voirExecution' => $voirExecution,
        ]);
    }
}
