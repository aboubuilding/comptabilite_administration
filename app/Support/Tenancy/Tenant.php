<?php

namespace App\Support\Tenancy;

/**
 * Contexte d'organisation courant. Fermé par défaut : sans contexte, les modèles
 * cloisonnés ne retournent aucune ligne et ne peuvent pas être créés.
 */
final class Tenant
{
    private static ?int $id = null;

    private static bool $lectureSeule = false;

    public static function definir(?int $organisationId, bool $lectureSeule = false): void
    {
        self::$id = $organisationId;
        self::$lectureSeule = $lectureSeule;
    }

    public static function id(): ?int
    {
        return self::$id;
    }

    public static function exiger(): int
    {
        return self::$id ?? throw new \LogicException('Aucune organisation dans le contexte courant.');
    }

    /** Accès d'assistance accordé au Super Administrateur (D7). */
    public static function lectureSeule(): bool
    {
        return self::$lectureSeule;
    }

    /** Exécute un traitement dans le contexte d'une organisation puis rétablit le précédent (jobs, plateforme). */
    public static function pour(int $organisationId, callable $traitement): mixed
    {
        [$id, $ls] = [self::$id, self::$lectureSeule];
        self::definir($organisationId);
        try {
            return $traitement();
        } finally {
            self::definir($id, $ls);
        }
    }

    public static function oublier(): void
    {
        self::definir(null);
    }
}
