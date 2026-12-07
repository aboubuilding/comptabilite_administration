<?php

namespace App\Http\Controllers;

use App\Enums\StatutPtba;
use App\Imports\FormatMinistere;
use App\Imports\ImportPtbaService;
use App\Models\Import;
use App\Models\Ptba;
use App\Support\Droits;
use App\Support\Regles;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function __construct(private readonly ImportPtbaService $service) {}

    public function index(Request $request)
    {
        $directions = $request->user()->directionsPour('imports.gerer');
        $cibles = Ptba::where('statut', StatutPtba::EnCours)->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))->orderBy('code')->get()
            ->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->intitule]);

        return view('imports.index', [
            'cibles' => $cibles, 'cible' => $request->integer('ptba_id') ?: null,
            'imports' => Import::with('ptba')->when($directions !== null, fn ($q) => $q->whereHas('ptba', fn ($p) => $p->whereIn('direction_id', $directions)))->latest('id')->paginate(15),
        ]);
    }

    public function modele(Request $request)
    {
        $detaille = $request->query('format') === 'detaille';

        return response()->download($this->service->modele($detaille ? 'detaille' : FormatMinistere::FORMAT), $detaille ? 'modele-ptba-detaille.xlsx' : 'modele-ptba.xlsx')->deleteFileAfterSend();
    }

    public function televerser(Request $request)
    {
        $d = $request->validate(['ptba_id' => ['required', Regles::existe('ptbas')], 'fichier' => ['required', 'file', 'max:5120'], 'maj_budget' => ['nullable', 'boolean']]);
        $import = $this->service->televerser(Ptba::findOrFail($d['ptba_id']), $d['fichier'], $request->user(), $request->boolean('maj_budget'));

        return $this->succes('Fichier contrôlé : vérifiez la prévisualisation avant d\'importer.', route('imports.show', $import));
    }

    public function show(Request $request, Import $import)
    {
        Droits::exiger($request->user(), 'imports.gerer', $import->ptba->direction_id);

        return view('imports.show', ['import' => $import, 'lignes' => $import->lignes()->get()]);
    }

    public function valider(Request $request, Import $import)
    {
        $this->service->importer($import, $request->user());

        return $this->succes('Import terminé.', route('ptbas.show', $import->ptba_id));
    }
}
