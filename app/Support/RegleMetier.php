<?php

namespace App\Support;

use RuntimeException;

/** Violation d'une règle de gestion : le message est destiné à l'utilisateur. */
class RegleMetier extends RuntimeException
{
    /** @param list<string> $details */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }

    public static function si(bool $condition, string $message): void
    {
        if ($condition) {
            throw new self($message);
        }
    }
}
