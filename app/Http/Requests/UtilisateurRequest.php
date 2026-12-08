<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Regles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UtilisateurRequest extends FormRequest
{
    public function authorize(): bool
    {
        $compte = $this->route('utilisateur');

        return $compte ? $this->user()->can('update', $compte) : $this->user()->can('create', User::class);
    }

    public function rules(): array
    {
        $utilisateur = $this->route('utilisateur');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($utilisateur?->id)],
            'password' => [$utilisateur ? 'nullable' : 'required', Password::defaults()],
            'fonction' => ['nullable', 'string', 'max:255'],
            'direction_id' => ['nullable', Regles::existe('directions')],
            'service_id' => ['nullable', Regles::existe('services')],
            'actif' => ['nullable', 'boolean'],
            'role_id' => ['required', Regles::existe('roles')],
        ];
    }

    public function attributes(): array
    {
        return ['role_id' => 'profil'];
    }
}
