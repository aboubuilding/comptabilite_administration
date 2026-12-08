<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Saisies de montants sur le budget d'un PTBA (budget d'une activité par source, répartition d'une composante par
 * source, programmation financière mensuelle). Le droit de saisie se vérifie pour la direction du PTBA ; les règles
 * budgétaires restent dans StructurePtbaService.
 */
abstract class SaisieBudgetPtbaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->peut('ptba.saisir', $this->route('ptba')?->direction_id);
    }

    /** @return array<string, array> règles d'un tableau de montants saisis en texte */
    protected static function montants(string $champ): array
    {
        return [$champ => ['nullable', 'array'], $champ.'.*' => ['nullable', 'string', 'max:30']];
    }
}
