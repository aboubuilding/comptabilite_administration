<?php

namespace App\Support\Audit;

use App\Models\JournalAudit;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Journal d'audit en ajout seul : qui (et à quel titre), quoi, quand, d'où, par quelle route.
 * Les secrets et coordonnées bancaires sont masqués.
 */
final class Journal
{
    /** Entrées écrites pendant la requête en cours (voir JournaliserActions). */
    private static int $ecritures = 0;

    public static function debuterRequete(): void
    {
        self::$ecritures = 0;
    }

    public static function ecritures(): int
    {
        return self::$ecritures;
    }

    private const SENSIBLES = ['password', 'remember_token', 'totp_secret', 'compte_bancaire', 'iban', 'banque', 'numero_compte', 'jeton'];

    private const IGNORES = ['created_at', 'updated_at'];

    public static function tracer(
        string $action,
        ?Model $objet = null,
        ?array $avant = null,
        ?array $apres = null,
        ?string $motif = null,
        ?int $organisationId = null,
    ): void {
        $requete = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $route = $requete?->route();

        JournalAudit::query()->create([
            'organisation_id' => $organisationId ?? Tenant::id() ?? ($objet?->getAttribute('organisation_id')),
            'user_id' => auth()->id(),
            'par_administrateur_general' => (bool) auth()->user()?->est_super_admin,
            'action' => $action,
            'objet_type' => $objet ? class_basename($objet) : null,
            'objet_id' => $objet?->getKey(),
            'objet_libelle' => $objet ? self::libelle($objet) : null,
            'avant' => self::nettoyer($avant),
            'apres' => self::nettoyer($apres),
            'motif' => $motif,
            'ip' => $requete?->ip(),
            'methode' => $route ? $requete->method() : null,
            'route' => $route ? mb_substr((string) ($route->getName() ?? $route->uri()), 0, 120) : null,
        ]);
        self::$ecritures++;
    }

    private static function libelle(Model $m): ?string
    {
        foreach (['reference', 'code', 'sigle', 'email', 'nom', 'libelle', 'intitule', 'raison_sociale', 'annee'] as $champ) {
            if (filled($m->getAttributes()[$champ] ?? null)) {
                return mb_substr((string) $m->getAttributes()[$champ], 0, 190);
            }
        }

        return null;
    }

    private static function nettoyer(?array $valeurs): ?array
    {
        if ($valeurs === null) {
            return null;
        }
        $valeurs = array_diff_key($valeurs, array_flip(self::IGNORES));
        foreach ($valeurs as $cle => $v) {
            if (in_array($cle, self::SENSIBLES, true) && filled($v)) {
                $valeurs[$cle] = '•••• (masqué)';
            }
        }

        return $valeurs;
    }
}
