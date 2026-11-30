<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccesAssistance;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Audit\Journal;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class OrganisationController extends Controller
{
    private function courante(): Organisation
    {
        return Organisation::findOrFail(Tenant::exiger());
    }

    public function edit()
    {
        return view('admin.organisation', [
            'organisation' => $this->courante(),
            'utilisateurs' => User::query()->deLOrganisation()->where('actif', true)->orderBy('name')->pluck('name', 'id'),
            'acces' => AccesAssistance::with('accordePar')->latest('id')->limit(5)->get(),
        ]);
    }

    public function update(Request $request)
    {
        $org = $this->courante();
        $d = $request->validate([
            'nom' => ['required', 'string', 'max:255'], 'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'email'],
            'admin_principal_id' => ['required', Rule::exists('users', 'id')->where('organisation_id', $org->id)],
            'afficher_publiquement' => ['nullable', 'boolean'], 'modes_passation' => ['nullable', 'string', 'max:2000'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:1024'],
        ]);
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

    public function accorderAssistance(Request $request)
    {
        $d = $request->validate(['motif' => ['required', 'string', 'min:10', 'max:255'], 'heures' => ['required', 'integer', 'between:1,72']]);
        $acces = AccesAssistance::create(['accorde_par' => $request->user()->id, 'motif' => $d['motif'], 'expire_le' => now()->addHours((int) $d['heures'])]);
        Journal::tracer('parametre_sensible', $acces, null, ['assistance' => 'accordée', 'heures' => $d['heures']], $d['motif']);

        return $this->succes('Accès d\'assistance en lecture seule accordé.');
    }

    public function revoquerAssistance(int $acces)
    {
        AccesAssistance::findOrFail($acces)->update(['revoque_le' => now()]);

        return $this->succes('Accès d\'assistance révoqué.');
    }
}
