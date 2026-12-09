<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Notification interne sur une saisie de dépense : à valider, validée ou rejetée. Aucun montant détaillé hors de l'organisation. */
class SaisieNotification extends Notification
{
    public const TYPES = ['a_valider' => 'Saisie à valider', 'validee' => 'Saisie validée', 'rejetee' => 'Saisie rejetée'];

    public function __construct(private readonly string $genre, private readonly array $donnees) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['genre' => $this->genre] + $this->donnees;
    }
}
