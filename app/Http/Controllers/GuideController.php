<?php

namespace App\Http\Controllers;

use App\Support\Audit\Journal;
use Illuminate\Support\Facades\Gate;

/** Guides illustrés par profil, produits par `npm run guide:pdf` et distribués tels quels. */
class GuideController extends Controller
{
    /** guide => permission qui y donne accès */
    public const GUIDES = [
        'administrateur' => 'organisation.gerer',
        'comptable' => 'engagements.saisir',
        'directeur' => 'audit.consulter',
    ];

    public function telecharger(string $profil)
    {
        Gate::authorize(self::GUIDES[$profil]);
        $chemin = base_path("resources/guides/guide-$profil.pdf");
        abort_unless(is_file($chemin), 404, 'Le guide n\'a pas encore été généré (npm run guide:pdf).');
        Journal::tracer('telechargement_guide', null, null, ['document' => "guide-$profil"]);

        return response()->download($chemin, "guide-$profil-ptba.pdf", ['Content-Type' => 'application/pdf']);
    }
}
