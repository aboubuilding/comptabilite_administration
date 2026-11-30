<?php

namespace App\Http\Controllers;

use App\Models\PieceJointe;
use App\Services\PieceJointeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PieceJointeController extends Controller
{
    public function __construct(private readonly PieceJointeService $service) {}

    public function store(Request $request, string $type, int $id)
    {
        $d = $request->validate(['fichier' => ['required', 'file', 'max:'.PieceJointeService::TAILLE_MAX_KO], 'categorie' => ['required', 'alpha_dash', 'max:40']]);
        $this->service->ajouter($this->service->objet($type, $id), $d['fichier'], $d['categorie'], $request->user());

        return $this->succes('Pièce jointe ajoutée.');
    }

    /** Téléchargement soumis au droit de consulter le dossier auquel la pièce est rattachée. */
    public function show(Request $request, PieceJointe $piece)
    {
        $objet = $this->service->objet($piece->objet_type, $piece->objet_id);
        abort_unless($this->service->peutConsulter($objet, $request->user()), 403);
        abort_unless(Storage::disk('local')->exists($piece->chemin), 404, 'Fichier introuvable.');

        return Storage::disk('local')->download($piece->chemin, $piece->nom_original);
    }

    public function destroy(Request $request, PieceJointe $piece)
    {
        $this->service->retirer($piece, $request->user());

        return $this->succes('Pièce retirée.');
    }
}
