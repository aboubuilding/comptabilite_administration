<?php

namespace App\Http\Requests;

class FinancementComposanteRequest extends SaisieBudgetPtbaRequest
{
    public function rules(): array
    {
        return self::montants('parts');
    }

    public function attributes(): array
    {
        return ['parts.*' => 'part de la source'];
    }
}
