<?php

namespace App\Http\Requests;

use App\Support\Regles;
use Illuminate\Foundation\Http\FormRequest;

class PtbaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:40', Regles::unique('ptbas', 'code', $this->route('ptba')?->id)],
            'intitule' => ['required', 'string', 'max:255'],
            'exercice_id' => ['required', Regles::existe('exercices_budgetaires')],
            'direction_id' => ['required', Regles::existe('directions')],
            'responsable_id' => ['required', Regles::existe('users')],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date'],
            'financement_partiel_autorise' => ['nullable', 'boolean'],
            'projet_id' => ['nullable', Regles::existe('projets')],
        ];
    }
}
