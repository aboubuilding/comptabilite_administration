<?php

namespace App\Http\Requests;

use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Fiche et paramètres de l'organisation courante. */
class OrganisationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->peut('organisation.gerer');
    }

    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:255'], 'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'email'],
            'admin_principal_id' => ['required', Rule::exists('users', 'id')->where('organisation_id', Tenant::exiger())],
            'afficher_publiquement' => ['nullable', 'boolean'], 'modes_passation' => ['nullable', 'string', 'max:2000'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:1024'],
        ];
    }

    public function attributes(): array
    {
        return ['nom' => 'nom', 'admin_principal_id' => 'administrateur principal', 'modes_passation' => 'modes de passation', 'logo' => 'logo'];
    }
}
