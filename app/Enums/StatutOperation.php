<?php

namespace App\Enums;

/**
 * État d'une saisie de la dépense. Il n'y a pas de validation : une saisie compte dès son enregistrement,
 * jusqu'à son éventuelle annulation motivée. Un paiement enregistré porte la valeur « confirme » (décaissé).
 */
enum StatutOperation: string
{
    case Valide = 'valide';
    case Confirme = 'confirme';
    case Annule = 'annule';

    /** Saisies qui comptent dans les montants. */
    public const ACTIFS = ['valide', 'confirme'];

    public function label(): string
    {
        return match ($this) {
            self::Valide => 'Enregistré', self::Confirme => 'Payé', self::Annule => 'Annulé',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Valide => 'primary', self::Confirme => 'success', self::Annule => 'dark',
        };
    }

    public function modifiable(): bool
    {
        return $this !== self::Annule;
    }

    public static function options(): array
    {
        $o = [];
        foreach (self::cases() as $c) {
            $o[$c->value] = $c->label();
        }

        return $o;
    }
}
