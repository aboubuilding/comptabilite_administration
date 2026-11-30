<?php

namespace App\Http\Controllers;

use App\Models\Decaissement;
use App\Models\Degagement;
use App\Models\Engagement;
use App\Models\Mandatement;
use App\Models\Mobilisation;
use App\Services\Execution as S;
use Illuminate\Http\Request;

/** Annulation motivée d'une saisie : elle reste visible et ne compte plus. */
class OperationController extends Controller
{
    private const TYPES = [
        'engagement' => [Engagement::class, S\EngagementService::class],
        'degagement' => [Degagement::class, S\DegagementService::class],
        'mandatement' => [Mandatement::class, S\MandatementService::class],
        'decaissement' => [Decaissement::class, S\DecaissementService::class],
        'mobilisation' => [Mobilisation::class, S\MobilisationService::class],
    ];

    public function agir(Request $request, string $type, int $id, string $action)
    {
        [$modele, $classe] = self::TYPES[$type];
        $operation = $modele::findOrFail($id);
        $d = $request->validate(['motif' => ['required', 'string', 'min:5', 'max:255']]);
        app($classe)->annuler($operation, $request->user(), $d['motif']);

        return $this->succes('Saisie annulée : elle reste visible avec son motif et ne compte plus.');
    }
}
