<?php

namespace App\Http\Requests;

use App\Models\Projet;
use App\Support\Regles;
use Illuminate\Foundation\Http\FormRequest;

class ProjetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $projet = $this->route('projet');

        return $projet ? $this->user()->can('update', $projet) : $this->user()->can('create', Projet::class);
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:40', Regles::unique('projets', 'code', $this->route('projet')?->id)],
            'intitule' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'rubrique_pip_id' => ['nullable', Regles::existe('rubriques_pip')],
            'direction_id' => ['nullable', Regles::existe('directions')],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
            'cout_total' => ['required', 'string', 'max:30'],
        ];
    }

    public function attributes(): array
    {
        return ['code' => 'code', 'intitule' => 'intitulé', 'rubrique_pip_id' => 'rubrique PIP', 'direction_id' => 'direction',
            'date_debut' => 'date de début', 'date_fin' => 'date de fin', 'cout_total' => 'coût total'];
    }
}
