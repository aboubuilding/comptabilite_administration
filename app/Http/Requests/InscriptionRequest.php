<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class InscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type_demande' => ['required', 'in:inscription,demonstration'],
            'nom' => ['required', 'string', 'max:255'],
            'sigle' => ['required', 'string', 'max:30', 'unique:organisations,sigle'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:50'],
            'email_organisation' => ['nullable', 'email', 'max:255'],
            'admin_nom' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'message' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['nom' => 'nom de l\'organisation', 'admin_nom' => 'nom de l\'administrateur', 'admin_email' => 'courriel de l\'administrateur', 'password' => 'mot de passe'];
    }
}
