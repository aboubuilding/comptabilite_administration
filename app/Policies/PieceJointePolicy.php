<?php

namespace App\Policies;

use App\Models\PieceJointe;
use App\Models\User;
use App\Services\PieceJointeService;

/** Pièce jointe : visible par qui peut consulter l'objet auquel elle est rattachée (dans l'organisation courante). */
class PieceJointePolicy
{
    public function __construct(private readonly PieceJointeService $service) {}

    public function view(User $user, PieceJointe $piece): bool
    {
        return $this->service->peutConsulter($this->service->objet($piece->objet_type, $piece->objet_id), $user);
    }
}
