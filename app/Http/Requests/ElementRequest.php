<?php

namespace App\Http\Requests;

use App\Enums\TypeElement;
use App\Support\Regles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ElementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => [$this->isMethod('post') ? 'required' : 'nullable', Rule::enum(TypeElement::class)],
            'parent_id' => ['nullable', Regles::existe('ptba_elements')],
            'code' => ['required', 'string', 'max:40'],
            'libelle' => ['required', 'string', 'max:255'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
            'description' => ['nullable', 'string', 'max:3000'],
            'budget' => ['nullable', 'string', 'max:30'],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date'],
            'responsable_id' => ['nullable', Regles::existe('users')],
            'sans_cout' => ['nullable', 'boolean'],
            'inscrit_pip' => ['nullable', 'boolean'],
            'rubrique_pip_id' => ['nullable', Regles::existe('rubriques_pip')],
        ];
    }
}
