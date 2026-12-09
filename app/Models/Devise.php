<?php

namespace App\Models;

use App\Support\Audit\Auditable;

/**
 * Devise d'une organisation. XOF (FCFA) est la devise de référence : budgets, contrôles et cumuls se font en XOF.
 * La parité, si elle existe (EUR : parité fixe), préremplit le taux d'une saisie, qui reste modifiable.
 */
class Devise extends Modele
{
    use Auditable;

    public const REFERENCE = 'XOF';

    /** Devises créées pour chaque organisation : [code, libellé, parité]. */
    public const PAR_DEFAUT = [
        ['XOF', 'Franc CFA (FCFA)', '1.000000'],
        ['EUR', 'Euro', '655.957000'],
        ['USD', 'Dollar des États-Unis', null],
    ];

    protected $table = 'devises';

    protected $casts = ['actif' => 'boolean', 'reference' => 'boolean', 'parite' => 'decimal:6'];

    public static function reference(): self
    {
        return self::where('reference', true)->firstOrFail();
    }

    /** Devises proposées à la saisie : actives, la référence en premier. */
    public static function choix()
    {
        return self::where('actif', true)->orderByDesc('reference')->orderBy('code')->get();
    }
}
