<?php

namespace App\Http\Controllers;

use App\Http\Requests\InscriptionRequest;
use App\Models\Organisation;
use App\Services\OrganisationService;
use Illuminate\Http\Request;

class PublicController extends Controller
{
    public function accueil()
    {
        // Uniquement des organisations réelles, actives et ayant autorisé l'affichage.
        return view('public.accueil', [
            'organisations' => Organisation::where('statut', 'active')->where('afficher_publiquement', true)->orderBy('nom')->get(['nom', 'sigle']),
        ]);
    }

    public function formulaireInscription(Request $request)
    {
        return view('public.inscription', ['type' => $request->query('type') === 'demonstration' ? 'demonstration' : 'inscription']);
    }

    public function inscrire(InscriptionRequest $request, OrganisationService $service)
    {
        $service->inscrire($request->validated());

        return $this->succes('Votre demande est enregistrée. Votre compte sera actif après approbation par l\'administrateur de la plateforme.', route('connexion'));
    }
}
