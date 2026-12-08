<?php

namespace App\Http\Requests;

use App\Models\Circuit;
use App\Models\CircuitPhase;
use App\Support\Pieces;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Phase d'un brouillon de circuit : libellé, type, validation facultative, pièces attendues. */
class CircuitPhaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('gerer', Circuit::class);
    }

    public function rules(): array
    {
        return [
            'libelle' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(CircuitPhase::TYPES))],
            'validation_requise' => ['nullable', 'boolean'],
            'pieces_requises' => ['nullable', 'array'],
            'pieces_requises.*' => [Rule::in(array_keys(Pieces::CATEGORIES))],
        ];
    }

    public function attributes(): array
    {
        return ['libelle' => 'libellé', 'type' => 'type', 'validation_requise' => 'validation', 'pieces_requises' => 'pièces exigées'];
    }
}
