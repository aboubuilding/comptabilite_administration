<?php

namespace App\Http\Controllers;

use App\Models\AccesAssistance;
use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Services\OrganisationService;
use App\Support\Audit\Journal;
use Illuminate\Http\Request;

/** Super Administrateur : gère les organisations, sans accès à leurs données financières. */
class PlateformeController extends Controller
{
    public function __construct(private readonly OrganisationService $service) {}

    public function index(Request $request)
    {
        return view('plateforme.index', [
            'organisations' => Organisation::withCount('users')->when($request->query('statut'), fn ($q, $s) => $q->where('statut', $s))->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function show(int $id)
    {
        $organisation = Organisation::with('adminPrincipal')->findOrFail($id);
        $acces = AccesAssistance::withoutGlobalScope('organisation')->where('organisation_id', $id)->whereNull('revoque_le')->where('expire_le', '>', now())->latest('id')->first();

        return view('plateforme.show', compact('organisation', 'acces'));
    }

    public function approuver(Request $request, int $id)
    {
        $this->service->approuver(Organisation::findOrFail($id), $request->user());

        return $this->succes('Organisation activée.');
    }

    public function decision(Request $request, int $id)
    {
        $d = $request->validate(['statut' => ['required', 'in:refusee,suspendue'], 'motif' => ['required', 'string', 'min:5', 'max:500']]);
        $this->service->refuserOuSuspendre(Organisation::findOrFail($id), $d['statut'], $d['motif'], $request->user());

        return $this->succes('Décision enregistrée.');
    }

    /** Journal des seules actions de plateforme : organisations et connexions du Super Administrateur. */
    public function journal()
    {
        return view('plateforme.journal', [
            'entrees' => JournalAudit::with(['utilisateur', 'organisation'])
                ->where(fn ($q) => $q->where('objet_type', 'Organisation')->orWhereNull('organisation_id')->orWhere('action', 'assistance_entree'))
                ->latest('id')->paginate(40),
        ]);
    }

    public function entrer(Request $request, int $id)
    {
        $acces = AccesAssistance::withoutGlobalScope('organisation')->where('organisation_id', $id)->whereNull('revoque_le')->where('expire_le', '>', now())->latest('id')->first();
        abort_unless($acces, 403, 'Aucune autorisation d\'assistance en cours pour cette organisation.');
        $request->session()->put('assistance_id', $acces->id);
        Journal::tracer('assistance_entree', null, null, ['expire_le' => $acces->expire_le->toIso8601String()], $acces->motif, $id);

        return redirect()->route('tableau-de-bord');
    }

    public function quitter(Request $request)
    {
        $request->session()->forget('assistance_id');

        return redirect()->route('plateforme.organisations.index');
    }
}
