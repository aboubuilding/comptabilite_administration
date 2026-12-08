<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrganisationRequest;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class OrganisationController extends Controller
{
    private function courante(): Organisation
    {
        return Organisation::findOrFail(Tenant::exiger());
    }

    public function edit()
    {
        Gate::authorize('update', $this->courante());

        return view('admin.organisation', [
            'organisation' => $this->courante(),
            'utilisateurs' => User::query()->deLOrganisation()->where('actif', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(OrganisationRequest $request)
    {
        $org = $this->courante();
        Gate::authorize('update', $org);
        $d = $request->validated();
        $modes = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($d['modes_passation'] ?? '')))));
        $champs = collect($d)->except(['logo', 'modes_passation'])->all();
        $champs['afficher_publiquement'] = $request->boolean('afficher_publiquement');
        $champs['parametres'] = array_merge($org->parametres ?? [], ['modes_passation' => $modes ?: Organisation::MODES_PASSATION]);
        if ($request->hasFile('logo')) {
            $champs['logo'] = $request->file('logo')->store('organisations/'.$org->id.'/logo', 'local');
        }
        $org->update($champs);

        return $this->succes('Organisation mise à jour.');
    }

    public function logo()
    {
        $org = $this->courante();
        abort_unless($org->logo && Storage::disk('local')->exists($org->logo), 404);

        return Storage::disk('local')->response($org->logo);
    }
}
