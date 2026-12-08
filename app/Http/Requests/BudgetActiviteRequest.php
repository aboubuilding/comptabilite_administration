<?php

namespace App\Http\Requests;

class BudgetActiviteRequest extends SaisieBudgetPtbaRequest
{
    public function rules(): array
    {
        return ['cout' => ['nullable', 'string', 'max:30']] + self::montants('credits');
    }

    public function attributes(): array
    {
        return ['cout' => 'budget de l\'activité', 'credits.*' => 'crédit'];
    }
}
