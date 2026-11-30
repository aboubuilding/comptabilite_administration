<?php

namespace App\Services\Reporting;

/** Un état : mêmes colonnes, lignes et totaux à l'écran, en Excel et en PDF. */
final class Etat
{
    /**
     * @param  list<array{0: string, 1: string}>  $colonnes  [libellé, type : texte|montant|taux|nombre]
     * @param  list<list<mixed>>  $lignes
     * @param  list<mixed>|null  $totaux
     */
    public function __construct(
        public readonly string $titre,
        public readonly string $sousTitre,
        public readonly array $colonnes,
        public readonly array $lignes,
        public readonly ?array $totaux = null,
    ) {}
}
