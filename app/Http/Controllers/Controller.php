<?php

namespace App\Http\Controllers;

use App\Models\Exercice;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Exercice actif choisi dans l'en-tête ; à défaut, le plus récent exercice ouvert. */
    public static function exerciceActif(): ?Exercice
    {
        $id = session('exercice_actif');

        return ($id ? Exercice::find($id) : null)
            ?? Exercice::where('statut', 'ouvert')->orderByDesc('annee')->first()
            ?? Exercice::orderByDesc('annee')->first();
    }

    /** Filtre d'exercice : « toutes » possible, l'exercice actif par défaut. */
    protected function exerciceFiltre(Request $request): ?int
    {
        $v = $request->query('exercice_id');

        return $v === 'tous' ? null : ((int) $v ?: self::exerciceActif()?->id);
    }

    /** Réussite : redirection avec message ; en AJAX, le message et l'adresse où aller (le message y est affiché). */
    protected function succes(string $message, ?string $url = null)
    {
        if (request()->expectsJson()) {
            session()->flash('succes', $message);

            return response()->json(['message' => $message, 'redirection' => $url ?? url()->previous()]);
        }

        return ($url ? redirect($url) : back())->with('succes', $message);
    }
}
