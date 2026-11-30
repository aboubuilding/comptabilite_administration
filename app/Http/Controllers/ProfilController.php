<?php

namespace App\Http\Controllers;

use App\Support\Audit\Journal;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ProfilController extends Controller
{
    public function edit(Request $request)
    {
        return view('auth.profil', ['secret' => $request->session()->get('totp_secret_propose')]);
    }

    public function motDePasse(Request $request)
    {
        $d = $request->validate(['actuel' => ['required', 'current_password'], 'password' => ['required', 'confirmed', Password::defaults()]]);
        $request->user()->update(['password' => $d['password']]);

        return $this->succes('Mot de passe modifié.');
    }

    public function preparerTotp(Request $request)
    {
        $request->session()->put('totp_secret_propose', Totp::secret());

        return back();
    }

    public function activerTotp(Request $request)
    {
        $secret = $request->session()->get('totp_secret_propose');
        if (! $secret || ! Totp::verifier($secret, (string) $request->input('code'), $request->user()->id)) {
            return back()->withErrors(['code' => 'Code incorrect : vérifiez l\'heure de votre appareil.']);
        }
        $request->user()->forceFill(['totp_secret' => $secret, 'totp_active_le' => now()])->save();
        $request->session()->forget('totp_secret_propose');
        Journal::tracer('parametre_sensible', $request->user(), null, ['double_authentification' => 'activée']);

        return $this->succes('Double authentification activée.');
    }

    public function desactiverTotp(Request $request)
    {
        $request->validate(['actuel' => ['required', 'current_password']]);
        $request->user()->forceFill(['totp_secret' => null, 'totp_active_le' => null])->save();
        Journal::tracer('parametre_sensible', $request->user(), null, ['double_authentification' => 'désactivée']);

        return $this->succes('Double authentification désactivée.');
    }
}
