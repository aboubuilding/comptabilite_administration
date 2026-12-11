<?php

namespace App\Services\Execution;

use App\Models\Evenement;
use App\Models\Operation;
use App\Models\User;
use App\Notifications\SaisieNotification;
use App\Support\Argent;
use App\Support\Tenancy\Tenant;

/**
 * Prévient les validateurs d'une saisie à valider (hors son auteur) et l'auteur de la décision prise.
 * Les destinataires sont toujours des utilisateurs de l'organisation de la dépense.
 */
class NotificationsSaisies
{
    public function aValider(Evenement $ev, Operation $op): void
    {
        $donnees = $this->donnees($ev, $op, 'Saisie à valider : '.$this->resume($ev, $op).'.');
        User::where('organisation_id', Tenant::id())->where('actif', true)->where('id', '!=', $ev->saisi_par)->get()
            ->filter(fn (User $u) => $u->peut('depenses.valider', $op->direction_id))
            ->each(fn (User $u) => $u->notify(new SaisieNotification('a_valider', $donnees)));
    }

    public function decision(Evenement $ev, Operation $op): void
    {
        $auteur = User::where('organisation_id', Tenant::id())->find($ev->saisi_par);
        if (! $auteur || $auteur->id === $ev->valide_par) {
            return;
        }
        $valide = $ev->statut === 'valide';
        $message = ($valide ? 'Votre saisie a été validée : ' : 'Votre saisie a été rejetée : ').$this->resume($ev, $op).'.'.(! $valide && $ev->motif_rejet ? ' Motif : '.$ev->motif_rejet : '');
        $auteur->notify(new SaisieNotification($valide ? 'validee' : 'rejetee', $this->donnees($ev, $op, $message)));
    }

    private function resume(Evenement $ev, Operation $op): string
    {
        return ($ev->phase?->libelle ?? 'Saisie').' de '.Argent::format(Argent::somme($ev->saisieComplete()->pluck('montant'))).' sur '.$op->reference;
    }

    private function donnees(Evenement $ev, Operation $op, string $message): array
    {
        return ['message' => $message, 'evenement_id' => $ev->id, 'operation_id' => $op->id, 'reference' => $op->reference];
    }
}
