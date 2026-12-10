<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit\Journal;

/** Guide de l'administrateur : PDF illustré, produit par `npm run guide:pdf` et distribué tel quel. */
class GuideController extends Controller
{
    public const FICHIER = 'resources/guides/guide-administrateur.pdf';

    public function telecharger()
    {
        $chemin = base_path(self::FICHIER);
        abort_unless(is_file($chemin), 404, 'Le guide n\'a pas encore été généré (npm run guide:pdf).');
        Journal::tracer('telechargement_guide', null, null, ['document' => 'guide-administrateur']);

        return response()->download($chemin, 'guide-administrateur-ptba.pdf', ['Content-Type' => 'application/pdf']);
    }
}
