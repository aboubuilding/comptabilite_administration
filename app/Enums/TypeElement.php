<?php

namespace App\Enums;

/** Un PTBA se compose de composantes (et de sous-composantes), elles-mêmes composées d'activités. */
enum TypeElement: string
{
    case Composante = 'composante';
    case Activite = 'activite';

    public function libelle(): string
    {
        return match ($this) {
            self::Composante => 'Composante', self::Activite => 'Activité',
        };
    }

    /** Ce qu'on peut ajouter sous un élément (null : directement sous le PTBA). @return list<self> */
    public static function sous(?string $typeParent): array
    {
        return match ($typeParent) {
            null => [self::Composante],
            self::Composante->value => [self::Composante, self::Activite],
            default => [],
        };
    }
}
