<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit\Journal;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function formulaire()
    {
        return view('auth.connexion');
    }

    public function connecter(Request $request)
    {
        $d = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::validate($d)) {
            Journal::tracer('echec_connexion', null, null, ['email' => $d['email']]);

            return back()->withInput($request->only('email'))->withErrors(['email' => 'Identifiants incorrects.']);
        }
        $user = User::where('email', $d['email'])->firstOrFail();
        if (! $user->actif || (! $user->est_super_admin && $user->organisation?->statut !== 'active')) {
            return back()->withErrors(['email' => 'Ce compte ou son organisation n\'est pas actif (demande en attente d\'approbation ou accès suspendu).']);
        }
        if ($user->totp_active_le) {
            $request->session()->put('totp_utilisateur', $user->id);

            return redirect()->route('connexion.code');
        }

        return $this->ouvrirSession($request, $user);
    }

    public function formulaireCode(Request $request)
    {
        return $request->session()->has('totp_utilisateur') ? view('auth.code') : redirect()->route('connexion');
    }

    public function verifierCode(Request $request)
    {
        $user = User::find($request->session()->get('totp_utilisateur'));
        if (! $user || ! Totp::verifier($user->totp_secret, (string) $request->input('code'), $user->id)) {
            return back()->withErrors(['code' => 'Code incorrect ou déjà utilisé.']);
        }
        $request->session()->forget('totp_utilisateur');

        return $this->ouvrirSession($request, $user);
    }

    private function ouvrirSession(Request $request, User $user)
    {
        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['derniere_connexion_le' => now()])->saveQuietly();
        Journal::tracer('connexion', null, null, null, null, $user->organisation_id);

        return redirect()->intended($user->est_super_admin ? route('plateforme.organisations.index') : route('tableau-de-bord'));
    }

    public function deconnecter(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('connexion');
    }
}
