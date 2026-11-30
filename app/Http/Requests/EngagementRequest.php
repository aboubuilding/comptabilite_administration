<?php

namespace App\Http\Requests;

use App\Support\Regles;
use Illuminate\Foundation\Http\FormRequest;

class EngagementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** « credit » = « ligne:source » ; les deux identifiants sont revérifiés dans l'organisation. */
    protected function prepareForValidation(): void
    {
        if (preg_match('/^(\d+):(\d+)$/', (string) $this->input('credit'), $m)) {
            $this->merge(['ligne_budgetaire_id' => $m[1], 'source_id' => $m[2]]);
        }
    }

    public function rules(): array
    {
        return [
            'ligne_budgetaire_id' => ['required', Regles::existe('lignes_budgetaires')],
            'source_id' => ['required', Regles::existe('sources_financement')],
            'montant' => ['required', 'string', 'max:30'],
            'date_engagement' => ['required', 'date'],
            'objet' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
            'fournisseur_id' => ['nullable', Regles::existe('fournisseurs')],
            'beneficiaire' => ['nullable', 'string', 'max:255'],
            'marche_id' => ['nullable', Regles::existe('marches')],
            'direction_id' => ['nullable', Regles::existe('directions')],
            'categorie_depense_id' => ['nullable', Regles::existe('categories_depenses')],
            'inscrit_pip' => ['nullable', 'boolean'],
            'rubrique_pip_id' => ['nullable', Regles::existe('rubriques_pip')],
            'tdr_id' => ['nullable', Regles::existe('tdrs')],
            'jeton' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function attributes(): array
    {
        return ['ligne_budgetaire_id' => 'ligne budgétaire et source', 'source_id' => 'source de financement', 'date_engagement' => 'date d\'engagement'];
    }
}
