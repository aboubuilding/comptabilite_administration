<?php

namespace App\Http\Requests;

class ProgrammationFinanciereRequest extends SaisieBudgetPtbaRequest
{
    public function rules(): array
    {
        return self::montants('mois');
    }

    public function attributes(): array
    {
        return ['mois.*' => 'montant du mois'];
    }
}
