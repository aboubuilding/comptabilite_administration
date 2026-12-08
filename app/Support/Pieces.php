<?php

namespace App\Support;

/** Catégories de pièces jointes de l'application (natures proposées au téléversement et attendues par une phase). */
final class Pieces
{
    public const CATEGORIES = [
        'justificatif' => 'Pièce justificative',
        'tdr' => 'Fichier du TDR',
        'contrat' => 'Contrat ou bon de commande',
        'passation' => 'Pièce de passation',
        'facture' => 'Facture',
        'service_fait' => 'Justificatif du service fait',
        'paiement' => 'Pièce de paiement',
    ];
}
