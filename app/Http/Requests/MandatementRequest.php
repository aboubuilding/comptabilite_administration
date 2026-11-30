<?php

namespace App\Http\Requests;

use App\Support\Regles;
use Illuminate\Foundation\Http\FormRequest;

class MandatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'engagement_id' => [$this->isMethod('post') ? 'required' : 'nullable', Regles::existe('engagements')],
            'montant' => ['required', 'string', 'max:30'],
            'date_mandat' => ['required', 'date'],
            'beneficiaire' => ['nullable', 'string', 'max:255'],
            'facture_id' => ['nullable', Regles::existe('factures')],
            'service_fait_le' => ['required', 'date'],
            'service_fait_description' => ['required', 'string', 'max:3000'],
            'observations' => ['nullable', 'string', 'max:3000'],
            'jeton' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function attributes(): array
    {
        return ['service_fait_le' => 'date du service fait', 'service_fait_description' => 'description du service fait', 'date_mandat' => 'date du mandat'];
    }
}
