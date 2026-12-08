<?php

namespace App\Http\Requests;

use App\Models\Projet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StatutProjetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changerStatut', $this->route('projet'));
    }

    public function rules(): array
    {
        return ['statut' => ['required', Rule::in(array_keys(Projet::STATUTS))], 'motif' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function attributes(): array
    {
        return ['statut' => 'statut', 'motif' => 'motif'];
    }
}
