<?php

namespace App\Http\Requests;

use App\Models\Decaissement;
use App\Support\Regles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecaissementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mandatement_id' => [$this->isMethod('post') ? 'required' : 'nullable', Regles::existe('mandatements')],
            'montant' => ['required', 'string', 'max:30'],
            'date_paiement' => ['required', 'date'],
            'mode_paiement' => ['required', Rule::in(array_keys(Decaissement::MODES))],
            'compte_tresorerie_id' => ['required', Regles::existe('comptes_tresorerie')],
            'beneficiaire' => ['nullable', 'string', 'max:255'],
            'reference_transaction' => ['nullable', 'string', 'max:100'],
            'jeton' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function attributes(): array
    {
        return ['compte_tresorerie_id' => 'compte ou caisse', 'date_paiement' => 'date de paiement'];
    }
}
