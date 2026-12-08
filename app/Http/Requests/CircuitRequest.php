<?php

namespace App\Http\Requests;

use App\Models\Circuit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Création (code, libellé, portée) ou modification (libellé, description) d'un circuit. */
class CircuitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('gerer', Circuit::class);
    }

    public function rules(): array
    {
        $creation = $this->route('circuit') === null;

        return array_merge([
            'libelle' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], $creation ? [
            'code' => ['required', 'alpha_dash', 'max:40'],
            'portee' => ['required', Rule::in(array_keys(Circuit::PORTEES))],
        ] : []);
    }

    public function attributes(): array
    {
        return ['libelle' => 'libellé', 'code' => 'code', 'portee' => 'portée', 'description' => 'description'];
    }
}
