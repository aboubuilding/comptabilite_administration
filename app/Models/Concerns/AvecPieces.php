<?php

namespace App\Models\Concerns;

use App\Models\PieceJointe;

trait AvecPieces
{
    public function pieces()
    {
        return $this->hasMany(PieceJointe::class, 'objet_id')->where('objet_type', class_basename($this))->latest('id');
    }

    public function aPiece(?string $categorie = null): bool
    {
        return $this->pieces()->when($categorie, fn ($q) => $q->where('categorie', $categorie))->exists();
    }
}
