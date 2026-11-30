<?php

namespace App\Http\Controllers;

use App\Support\Droits;
use App\Support\Referentiels;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ReferentielController extends Controller
{
    public function index(Request $request, string $ref)
    {
        $def = Referentiels::charger($ref);
        Droits::exiger($request->user(), $def['consulter']);
        $elements = $def['modele']::query()
            ->when($request->query('q'), fn ($q, $s) => $q->where(function ($q) use ($def, $s) {
                foreach ($def['recherche'] as $c) {
                    $q->orWhere($c, 'like', "%$s%");
                }
            }))->orderBy($def['tri'])->paginate(25)->withQueryString();

        return view('referentiels.index', compact('def', 'ref', 'elements'));
    }

    private function formulaire(Request $request, string $ref, ?Model $element)
    {
        $def = Referentiels::charger($ref, $element);
        Droits::exiger($request->user(), $def['gerer']);
        // Un formulaire de moins de 5 champs s'ouvre en fenêtre modale depuis la liste.
        if (count($def['champs']) < 5) {
            return redirect()->route('referentiels.index', $ref);
        }

        return view('referentiels.form', compact('def', 'ref', 'element'));
    }

    public function create(Request $request, string $ref)
    {
        return $this->formulaire($request, $ref, null);
    }

    public function edit(Request $request, string $ref, int $id)
    {
        return $this->formulaire($request, $ref, Referentiels::charger($ref)['modele']::findOrFail($id));
    }

    public function store(Request $request, string $ref)
    {
        return $this->enregistrer($request, $ref, null);
    }

    public function update(Request $request, string $ref, int $id)
    {
        return $this->enregistrer($request, $ref, Referentiels::charger($ref)['modele']::findOrFail($id));
    }

    private function enregistrer(Request $request, string $ref, ?Model $element)
    {
        $def = Referentiels::charger($ref, $element);
        Droits::exiger($request->user(), $def['gerer']);
        $d = $request->validate(array_map(fn ($c) => $c['regles'], $def['champs']), [], array_map(fn ($c) => mb_strtolower($c['libelle']), $def['champs']));
        foreach ($def['champs'] as $nom => $c) {
            if (($c['type'] ?? '') === 'checkbox') {
                $d[$nom] = $request->boolean($nom);
            } elseif (($d[$nom] ?? null) === '') {
                $d[$nom] = null;
            }
        }
        if (isset($def['controle'])) {
            $def['controle']($d, $element);
        }
        $element ? $element->update($d) : $def['modele']::create($d);

        return $this->succes('Enregistrement effectué.', route('referentiels.index', $ref));
    }
}
