<?php

namespace App\Http\Requests;

use App\Support\Regles;
use Illuminate\Foundation\Http\FormRequest;

class TdrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // L'activité ne se choisit qu'à la création.
            'activite_element_id' => [$this->isMethod('post') ? 'required' : 'nullable', Regles::existe('ptba_elements')],
            'titre' => ['required', 'string', 'max:255'],
            'montant' => ['required', 'string', 'max:30'],
            'responsable_id' => ['nullable', Regles::existe('users')],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date'],
            'contexte' => ['nullable', 'string', 'max:10000'],
            'objectifs' => ['nullable', 'string', 'max:10000'],
            'resultats_attendus' => ['nullable', 'string', 'max:10000'],
            'methodologie' => ['nullable', 'string', 'max:10000'],
        ];
    }

    public function attributes(): array
    {
        return ['activite_element_id' => 'activité', 'titre' => 'intitulé', 'date_debut' => 'début', 'date_fin' => 'fin'];
    }
}
