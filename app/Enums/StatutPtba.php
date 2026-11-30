<?php

namespace App\Enums;

/** Un PTBA est saisissable tant qu'il est en cours ; la clôture le fige. Aucune étape de validation. */
enum StatutPtba: string
{
    case EnCours = 'en_execution';
    case Cloture = 'cloture';
    case Archive = 'archive';

    /** PTBA dont les crédits comptent dans les indicateurs. */
    public const EXECUTOIRES = ['en_execution', 'cloture', 'archive'];

    public function label(): string
    {
        return match ($this) {
            self::EnCours => 'En cours', self::Cloture => 'Clôturé', self::Archive => 'Archivé',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::EnCours => 'success', self::Cloture, self::Archive => 'dark',
        };
    }

    /** La réouverture d'un PTBA clôturé permet de compléter ou corriger les saisies. */
    public function peutPasserA(self $cible): bool
    {
        return in_array($cible, match ($this) {
            self::EnCours => [self::Cloture],
            self::Cloture => [self::EnCours, self::Archive],
            self::Archive => [],
        }, true);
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
