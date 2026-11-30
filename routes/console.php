<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('ptba:super-admin {email} {nom}', function (string $email, string $nom) {
    $motDePasse = $this->secret('Mot de passe (10 caractères, majuscules, minuscules et chiffres)');
    $v = Validator::make(['email' => $email, 'password' => $motDePasse], ['email' => 'required|email|unique:users,email', 'password' => ['required', Password::defaults()]]);
    if ($v->fails()) {
        foreach ($v->errors()->all() as $e) {
            $this->error($e);
        }

        return 1;
    }
    $user = new User(['name' => $nom, 'email' => $email, 'password' => $motDePasse, 'actif' => true]);
    $user->est_super_admin = true;
    $user->save();
    $this->info("Super Administrateur {$email} créé.");

    return 0;
})->purpose('Créer le premier Super Administrateur');
