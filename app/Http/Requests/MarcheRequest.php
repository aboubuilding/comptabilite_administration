<?php

namespace App\Http\Requests;

use App\Models\Marche;
use App\Models\Organisation;
use App\Support\Regles;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarcheRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'objet' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Marche::TYPES))],
            'mode_passation' => ['required', Rule::in(Organisation::findOrFail(Tenant::exiger())->modesPassation())],
            'exercice_id' => ['required', Regles::existe('exercices_budgetaires')],
            'fournisseur_id' => ['required', Regles::existe('fournisseurs')],
            'ligne_budgetaire_id' => ['nullable', Regles::existe('lignes_budgetaires')],
            'activite_element_id' => ['nullable', Regles::existe('ptba_elements')],
            'montant' => ['required', 'string', 'max:30'],
            'date_signature' => ['nullable', 'date'],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
        ];
    }
}
