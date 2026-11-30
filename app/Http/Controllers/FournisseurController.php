<?php

namespace App\Http\Controllers;

use App\Models\Decaissement;
use App\Models\Degagement;
use App\Models\Direction;
use App\Models\Exercice;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\Mandatement;
use App\Models\Ptba;
use App\Support\Argent;
use App\Support\Audit\Journal;
use Illuminate\Http\Request;

/** Fiche fournisseur : historique et état des paiements. */
class FournisseurController extends Controller
{
    public function show(Request $request, Fournisseur $fournisseur)
    {
        $u = $request->user();
        $voirExecution = $u->peut('engagements.consulter');
        $engagements = $voirExecution ? $fournisseur->engagements()->with(['ptba', 'exercice', 'direction'])
            ->when($request->query('exercice_id'), fn ($q, $v) => $q->where('exercice_id', $v))
            ->when($request->query('direction_id'), fn ($q, $v) => $q->where('direction_id', $v))
            ->when($request->query('ptba_id'), fn ($q, $v) => $q->where('ptba_id', $v))
            ->when($u->directionsPour('engagements.consulter') !== null, fn ($q) => $q->whereIn('direction_id', $u->directionsPour('engagements.consulter')))
            ->latest('date_engagement')->get() : collect();
        $mandats = Mandatement::with('engagement')->whereIn('engagement_id', $engagements->pluck('id'))->latest('date_mandat')->get();
        $paiements = Decaissement::with('mandatement')->whereIn('mandatement_id', $mandats->pluck('id'))->latest('date_paiement')->get();
        $valides = $engagements->filter(fn ($e) => $e->statut->value === 'valide');
        $degage = Argent::somme(Degagement::whereIn('engagement_id', $valides->pluck('id'))->where('statut', 'valide')->pluck('montant'));
        $engage = Argent::moins(Argent::somme($valides->pluck('montant')), $degage);
        $paye = Argent::somme($paiements->filter(fn ($p) => $p->statut->value === 'confirme')->pluck('montant'));

        return view('fournisseurs.show', [
            'fournisseur' => $fournisseur, 'engagements' => $engagements, 'mandats' => $mandats, 'paiements' => $paiements,
            'marches' => $u->peut('marches.consulter') ? $fournisseur->marches()->latest('id')->get() : collect(),
            'factures' => $u->peut('marches.consulter') ? Facture::with('marche')->whereHas('marche', fn ($q) => $q->where('fournisseur_id', $fournisseur->id))->get() : collect(),
            'engage' => $engage, 'paye' => $paye, 'reste' => Argent::moins($engage, $paye),
            'exercices' => Exercice::orderByDesc('annee')->pluck('annee', 'id'),
            'directions' => Direction::orderBy('code')->pluck('libelle', 'id'),
            'ptbas' => Ptba::orderBy('code')->pluck('code', 'id'),
            'voirExecution' => $voirExecution,
        ]);
    }

    /** Consultation des coordonnées bancaires : permission dédiée et journalisation. */
    public function coordonnees(Fournisseur $fournisseur)
    {
        Journal::tracer('consultation_coordonnees_bancaires', $fournisseur);

        return back()->with('coordonnees', ['banque' => $fournisseur->banque, 'compte' => $fournisseur->compte_bancaire]);
    }

    public function majCoordonnees(Request $request, Fournisseur $fournisseur)
    {
        $d = $request->validate(['banque' => ['nullable', 'string', 'max:255'], 'compte_bancaire' => ['nullable', 'string', 'max:100']]);
        $fournisseur->update($d);
        Journal::tracer('modification_coordonnees_bancaires', $fournisseur);

        return $this->succes('Coordonnées bancaires enregistrées (chiffrées).');
    }
}
