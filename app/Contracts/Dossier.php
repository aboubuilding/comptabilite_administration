<?php

namespace App\Contracts;

/** Élément rattaché à une direction, désignable et consultable (pièces, audit, droits). */
interface Dossier
{
    public function directionDossier(): ?int;

    public function libelleDossier(): string;

    public function urlDossier(): string;
}
