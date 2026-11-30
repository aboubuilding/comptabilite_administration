<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/** Double authentification TOTP (RFC 6238, SHA-1, 6 chiffres, 30 secondes). */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string
    {
        $s = '';
        for ($i = 0; $i < 32; $i++) {
            $s .= self::ALPHABET[random_int(0, 31)];
        }

        return $s;
    }

    public static function code(string $secret, int $pas): string
    {
        $bits = '';
        foreach (str_split($secret) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $cle = '';
        foreach (str_split($bits, 8) as $octet) {
            if (strlen($octet) === 8) {
                $cle .= chr(bindec($octet));
            }
        }
        $h = hash_hmac('sha1', pack('J', $pas), $cle, true);
        $o = ord($h[19]) & 0x0F;
        $n = (unpack('N', substr($h, $o, 4))[1] & 0x7FFFFFFF) % 1_000_000;

        return str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    /** Vérifie le code (tolérance d'un pas) et refuse sa réutilisation. */
    public static function verifier(string $secret, string $code, int $userId): bool
    {
        $maintenant = intdiv(time(), 30);
        foreach ([$maintenant - 1, $maintenant, $maintenant + 1] as $pas) {
            if (hash_equals(self::code($secret, $pas), trim($code))) {
                return Cache::add("totp:$userId:$pas", true, 120);
            }
        }

        return false;
    }
}
