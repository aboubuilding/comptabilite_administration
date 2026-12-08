<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DecisionOrganisationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->est_super_admin;
    }

    public function rules(): array
    {
        return ['statut' => ['required', 'in:refusee,suspendue'], 'motif' => ['required', 'string', 'min:5', 'max:500']];
    }

    public function attributes(): array
    {
        return ['statut' => 'décision', 'motif' => 'motif'];
    }
}
