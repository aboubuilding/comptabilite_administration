<?php

namespace App\Http\Controllers;

use App\Models\Mobilisation;
use App\Services\Execution as S;
use Illuminate\Http\Request;

/** Annulation motivée d'une mobilisation : elle reste visible et ne compte plus. (Les dépenses passent par DepenseController.) */
class OperationController extends Controller
{
    private const TYPES = [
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
