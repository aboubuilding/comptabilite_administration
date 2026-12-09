<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Montants en décimal exact. Aucun float n'est accepté (règle non négociable n° 2).
 * Les montants circulent sous forme de chaînes « 1234567.00 ».
 */
final class Argent
{
    public static function d(BigDecimal|string|int|null $v): BigDecimal
    {
        if ($v instanceof BigDecimal) {
            return $v;
        }

        return $v === null || $v === '' ? BigDecimal::zero() : BigDecimal::of($v);
    }

    public static function str(BigDecimal|string|int|null $v): string
    {
        return self::d($v)->toScale(2, RoundingMode::HalfUp)->toString();
    }

    public static function plus(BigDecimal|string|int|null ...$valeurs): string
    {
        return self::somme($valeurs);
    }

    public static function moins(BigDecimal|string|int|null $a, BigDecimal|string|int|null ...$b): string
    {
        $r = self::d($a);
        foreach ($b as $v) {
            $r = $r->minus(self::d($v));
        }

        return self::str($r);
    }

    public static function somme(iterable $valeurs): string
    {
        $r = BigDecimal::zero();
        foreach ($valeurs as $v) {
            $r = $r->plus(self::d($v));
        }

        return self::str($r);
    }

    public static function cmp(BigDecimal|string|int|null $a, BigDecimal|string|int|null $b): int
    {
        return self::d($a)->compareTo(self::d($b));
    }

    public static function superieur($a, $b): bool
    {
        return self::cmp($a, $b) > 0;
    }

    public static function egal($a, $b): bool
    {
        return self::cmp($a, $b) === 0;
    }

    public static function positif($v): bool
    {
        return self::cmp($v, 0) > 0;
    }

    public static function min($a, $b): string
    {
        return self::str(self::cmp($a, $b) <= 0 ? $a : $b);
    }

    public static function max($a, $b): string
    {
        return self::str(self::cmp($a, $b) >= 0 ? $a : $b);
    }

    /** Taux en % calculé sur des montants cumulés ; null si le dénominateur est nul (affiché « — »). */
    public static function taux($numerateur, $denominateur): ?string
    {
        if (self::cmp($denominateur, 0) === 0) {
            return null;
        }

        return self::d($numerateur)->multipliedBy(100)->dividedBy(self::d($denominateur), 2, RoundingMode::HalfUp)->toString();
    }

    /** Saisie française « 40 000 000,50 » → « 40000000.50 » ; null si la valeur n'est pas un montant. */
    public static function normaliser(mixed $saisie): ?string
    {
        if (is_float($saisie)) {
            // Cellules Excel numériques : conversion textuelle immédiate, avant tout calcul.
            $saisie = number_format($saisie, 2, '.', '');
        }
        if (is_int($saisie)) {
            $saisie = (string) $saisie;
        }
        if (! is_string($saisie)) {
            return null;
        }
        $s = str_replace([' ', "\u{00A0}", "\u{202F}", 'FCFA'], '', trim($saisie));
        $s = str_replace(',', '.', $s);

        return preg_match('/^-?\d{1,16}(\.\d{1,2})?$/', $s) ? self::str($s) : null;
    }

    public static function format($v, bool $devise = true): string
    {
        $s = self::str($v);
        $negatif = str_starts_with($s, '-');
        [$entier, $dec] = explode('.', ltrim($s, '-'));
        $entier = strrev(implode(' ', str_split(strrev($entier), 3)));

        return ($negatif ? '-' : '').$entier.($dec !== '00' ? ','.$dec : '').($devise ? ' FCFA' : '');
    }

    /** Contre-valeur XOF d'un montant en devise : montant × taux, arrondi au centime (demi supérieur). */
    public static function convertir($montant, $taux): string
    {
        return self::d($montant)->multipliedBy(self::d($taux))->toScale(2, RoundingMode::HalfUp)->toString();
    }

    /** Taux de change saisi « 655,957 » → « 655.957000 » ; null si ce n'est pas un taux positif (6 décimales au plus). */
    public static function normaliserCours(mixed $saisie): ?string
    {
        if (is_int($saisie)) {
            $saisie = (string) $saisie;
        }
        if (! is_string($saisie)) {
            return null;
        }
        $s = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($saisie));
        if (! preg_match('/^\d{1,12}(\.\d{1,6})?$/', $s)) {
            return null;
        }
        $cours = self::d($s)->toScale(6)->toString();

        return self::cmp($cours, 0) > 0 ? $cours : null;
    }

    /** « 655.957000 » → « 655,957 ». */
    public static function formatCours($cours): string
    {
        $s = rtrim(rtrim(self::d($cours)->toScale(6)->toString(), '0'), '.');

        return str_replace('.', ',', $s);
    }

    /** Montant dans sa devise : « 1 000 EUR », ou « 1 000 FCFA » pour la devise de référence. */
    public static function formatDevise($v, ?string $code): string
    {
        return $code === null || $code === 'XOF' ? self::format($v) : self::format($v, false).' '.$code;
    }

    public static function formatTaux(?string $taux): string
    {
        return $taux === null ? '—' : str_replace('.', ',', $taux).' %';
    }
}
