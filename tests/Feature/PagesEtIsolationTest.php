<?php

use App\Models as M;
use App\Services\Reporting\EtatsService;
use App\Support\Tenancy\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\ReglesInterface;

function compte(string $email): M\User
{
    return M\User::where('email', $email)->firstOrFail();
}

function visiter($test, M\User $user, string $url)
{
    Tenant::oublier();
    Auth::forgetUser();

    return $test->actingAs(M\User::find($user->id))->get($url);
}

/** Toutes les pages d'une organisation, construites à partir de ses données réelles. */
function urlsDe(int $organisation): array
{
    return Tenant::pour($organisation, function () {
        $urls = ['/tdrs', '/tdrs/creer', '/tableau-de-bord', '/profil', '/ptbas', '/ptbas/creer', '/projets', '/projets/creer', '/circuits', '/activites', '/suivi-physique',
            '/financements', '/mobilisations', '/mobilisations/creer', '/engagements', '/engagements?rattachement=hors_ptba', '/engagements/creer', '/engagements/creer?rattachement=hors_ptba',
            '/mandatements', '/mandatements/creer', '/mandatements?a_payer=1', '/decaissements', '/decaissements/creer', '/lignes-hors-ptba', '/lignes-hors-ptba/creer',
            '/marches', '/marches/creer', '/livrables', '/factures', '/situation', '/etats', '/imports', '/audit', '/audit/parcours',
            '/administration/organisation', '/administration/utilisateurs', '/administration/utilisateurs/create', '/imports/modele'];
        foreach (['directions', 'services', 'exercices', 'bailleurs', 'sources', 'fournisseurs', 'comptes-tresorerie', 'categories', 'rubriques-pip'] as $ref) {
            array_push($urls, "/referentiels/$ref", "/referentiels/$ref/creer");
        }
        foreach (['direction', 'ptba', 'composante', 'activite', 'source', 'bailleur', 'exercice', 'ligne'] as $par) {
            $urls[] = "/situation?par=$par&exercice_id=tous";
        }

        return $urls;
    });
}

/** URL portant l'identifiant d'une donnée : doivent donner 404 à une autre organisation. */
function urlsObjets(int $organisation): array
{
    return Tenant::pour($organisation, function () {
        $urls = [];
        foreach (M\Ptba::all() as $p) {
            array_push($urls, "/ptbas/{$p->id}/modifier", "/ptbas/{$p->id}/excel");
            foreach (['plan', 'synthese', 'budget', 'suivi', 'gestion'] as $onglet) {
                $urls[] = "/ptbas/{$p->id}?onglet=$onglet";
            }
        }
        $ouverte = M\Ptba::where('code', 'PTBA-DPSE-2026')->first()?->versionCourante();
        if ($ouverte) {
            $noeud = $ouverte->elements()->whereHas('element', fn ($q) => $q->where('type', 'activite'))->first();
            $p = $ouverte->ptba_id;
            array_push($urls, "/ptbas/$p/elements-nouveau?parent={$noeud->parent_element_id}", "/ptbas/$p/elements/{$noeud->ptba_element_id}?modale=budget",
                "/ptbas/$p/elements/{$noeud->parent_element_id}?modale=repartition", "/ptbas/$p/elements/{$noeud->ptba_element_id}/programmation");
        }
        foreach (M\CircuitVersion::all() as $v) {
            array_push($urls, "/circuits/{$v->circuit_id}", "/circuits/{$v->circuit_id}?version={$v->id}");
        }
        foreach (M\Projet::all() as $projet) {
            array_push($urls, "/projets/{$projet->id}", "/projets/{$projet->id}/modifier");
        }
        foreach (['engagements' => M\Engagement::class, 'mandatements' => M\Mandatement::class, 'decaissements' => M\Decaissement::class, 'mobilisations' => M\Mobilisation::class,
            'marches' => M\Marche::class, 'fournisseurs' => M\Fournisseur::class, 'imports' => M\Import::class] as $base => $classe) {
            foreach ($classe::all() as $o) {
                $urls[] = "/$base/{$o->id}";
            }
        }
        foreach (['engagements' => M\Engagement::class, 'mandatements' => M\Mandatement::class, 'decaissements' => M\Decaissement::class, 'mobilisations' => M\Mobilisation::class] as $base => $classe) {
            if ($o = $classe::where('statut', '!=', 'annule')->first()) {
                $urls[] = "/$base/{$o->id}/modifier";
            }
        }
        foreach (M\Tdr::all() as $t) {
            array_push($urls, "/tdrs/{$t->id}", "/tdrs/{$t->id}/pdf");
        }
        if ($t = M\Tdr::where('statut', 'actif')->first()) {
            array_push($urls, "/tdrs/{$t->id}/modifier", "/engagements/creer?tdr={$t->id}", "/engagements/creer?activite={$t->activite_element_id}",
                "/tdrs/creer?activite={$t->activite_element_id}", "/marches/creer?activite={$t->activite_element_id}");
        }
        if ($m = M\Marche::first()) {
            $urls[] = "/marches/{$m->id}/modifier";
        }
        foreach (M\LigneBudgetaire::whereNull('ptba_id')->get() as $l) {
            $urls[] = "/lignes-hors-ptba/{$l->id}";
        }
        foreach (M\Engagement::all() as $e) {
            $urls[] = "/audit/parcours/{$e->id}";
        }
        foreach (['directions' => M\Direction::class, 'sources' => M\SourceFinancement::class, 'bailleurs' => M\Bailleur::class, 'fournisseurs' => M\Fournisseur::class, 'exercices' => M\Exercice::class] as $ref => $classe) {
            if ($o = $classe::first()) {
                $urls[] = "/referentiels/$ref/{$o->id}/modifier";
            }
        }
        foreach (M\PieceJointe::limit(6)->get() as $piece) {
            $urls[] = "/pieces/{$piece->id}";
        }
        if ($u = M\User::query()->deLOrganisation()->first()) {
            $urls[] = "/administration/utilisateurs/{$u->id}/edit";
        }

        return $urls;
    });
}

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->orgA = M\Organisation::where('sigle', 'MPD-DEMO')->value('id');
    $this->orgB = M\Organisation::where('sigle', 'ADE-DEMO')->value('id');
});

it('affiche toutes les pages sans erreur, pour chaque profil et selon ses droits', function () {
    $problemes = [];
    $urls = array_merge(urlsDe($this->orgA), urlsObjets($this->orgA));
    $profils = ['admin', 'directeur', 'comptable'];
    $reussites = [];
    $interface = [];
    foreach ($profils as $profil) {
        $user = compte("$profil@demo.test");
        foreach ($urls as $url) {
            $r = visiter($this, $user, $url);
            if (! in_array($r->getStatusCode(), [200, 302, 403], true)) {
                $problemes[$url.' ['.$profil.']'] = $r->getStatusCode().' '.substr((string) ($r->exception?->getMessage()), 0, 250);
                if (count($problemes) >= 8) {
                    break 2;
                }
            }
            if ($r->getStatusCode() === 200) {
                $reussites[$url] = true;
                if (str_contains((string) $r->headers->get('content-type'), 'text/html')) {
                    foreach (ReglesInterface::controler($r->getContent()) as $manquement) {
                        $interface[$manquement] ??= $url.' ['.$profil.']';
                    }
                }
            }
        }
    }
    expect($problemes)->toBe([]);
    expect($interface)->toBe([]);
    // Chaque page est affichable par au moins un profil, sauf les formulaires courts devenus des fenêtres modales :
    // leur ancienne adresse renvoie à la liste.
    $courts = '~^/referentiels/(directions|services|exercices|categories|rubriques-pip)/(creer|\d+/modifier)$~';
    expect(array_values(array_filter(array_diff($urls, array_keys($reussites)), fn ($u) => ! preg_match($courts, $u))))->toBe([]);
    visiter($this, compte('admin@demo.test'), '/referentiels/directions/creer')->assertRedirect('/referentiels/directions');
});

it('ne montre jamais les données d\'une organisation à une autre', function () {
    $fuites = [];
    $objets = urlsObjets($this->orgA);
    expect(count($objets))->toBeGreaterThan(80);
    // Les trois profils de B : même avec leurs droits, tout objet de A est introuvable.
    foreach (['admin.eau@demo.test', 'comptable.eau@demo.test', 'directeur.eau@demo.test'] as $email) {
        $intrus = compte($email);
        foreach ($objets as $url) {
            $r = visiter($this, $intrus, $url);
            if (! in_array($r->getStatusCode(), [403, 404], true)) {
                $fuites[$url.' ['.$email.']'] = $r->getStatusCode();
            }
        }
    }
    expect($fuites)->toBe([]);

    // Les listes, états et exports de B ne contiennent aucune référence ni nom propre à A.
    $marques = Tenant::pour($this->orgA, fn () => M\Engagement::pluck('reference')->merge(M\Ptba::pluck('intitule'))->merge(M\Fournisseur::where('code', '!=', 'F001')->pluck('raison_sociale'))->all());
    $referencesB = Tenant::pour($this->orgB, fn () => M\Engagement::pluck('reference')->all());
    $marques = array_diff($marques, $referencesB);
    foreach (['comptable.eau@demo.test', 'admin.eau@demo.test'] as $email) {
        foreach (array_merge(urlsDe($this->orgB), array_map(fn ($e) => "/etats/$e?exercice_id=tous", ['ptba-direction', 'financements', 'engagements', 'mandatements', 'decaissements', 'non-soldes'])) as $url) {
            $r = visiter($this, compte($email), $url);
            if ($r->getStatusCode() === 200) {
                foreach (['Ministère DÉMO de la Planification', 'Cabinet Conseil Horizon', 'Renforcement des capacités'] as $marque) {
                    expect(str_contains($r->getContent(), e($marque)))->toBeFalse("$marque visible sur $url par $email");
                }
            }
        }
    }
    // Un état forgé avec l'identifiant d'un PTBA étranger ne donne rien.
    $ptbaA = Tenant::pour($this->orgA, fn () => M\Ptba::value('id'));
    expect(visiter($this, compte('comptable.eau@demo.test'), "/etats/ptba-complet?ptba_id=$ptbaA")->status())->toBe(404);
});

it('refuse les écritures croisées et l\'assignation d\'identifiants étrangers', function () {
    [$engagement, $ligne, $source, $fournisseur] = Tenant::pour($this->orgA, fn () => [M\Engagement::where('statut', 'valide')->first(), M\LigneBudgetaire::first(), M\SourceFinancement::first(), M\Fournisseur::first()]);
    $intrus = compte('comptable.eau@demo.test');
    Tenant::oublier();
    $this->actingAs($intrus)->post("/operations/engagement/{$engagement->id}/annuler", ['motif' => 'Tentative'])->assertNotFound();
    Tenant::oublier();
    $this->actingAs($intrus)->post("/pieces/Engagement/{$engagement->id}", ['categorie' => 'justificatif', 'fichier' => UploadedFile::fake()->create('a.pdf', 2, 'application/pdf')])->assertNotFound();
    Tenant::oublier();
    $this->actingAs($intrus)->from('/engagements/creer')->post('/engagements', ['ligne_budgetaire_id' => $ligne->id, 'source_id' => $source->id, 'fournisseur_id' => $fournisseur->id,
        'montant' => '1000', 'date_engagement' => '2026-05-05', 'objet' => 'Intrusion'])->assertSessionHasErrors(['ligne_budgetaire_id', 'source_id', 'fournisseur_id']);
    expect(Tenant::pour($this->orgA, fn () => M\Engagement::find($engagement->id)->statut->value))->toBe('valide');
});

it('laisse l\'administrateur général lire et écrire dans l\'organisation choisie, en journalisant ses actions', function () {
    $super = compte('superadmin@demo.test');
    visiter($this, $super, '/engagements')->assertRedirect('/plateforme/organisations');
    visiter($this, $super, "/plateforme/organisations/{$this->orgA}")->assertOk()->assertSee('Entrer dans l');
    Tenant::oublier();

    $this->actingAs($super)->post("/plateforme/organisations/{$this->orgA}/entrer")->assertRedirect('/tableau-de-bord');
    $this->get('/engagements')->assertOk()->assertSee('administrateur général');
    $e = Tenant::pour($this->orgA, fn () => M\Engagement::where('statut', 'valide')->whereDoesntHave('mandatements')->whereDoesntHave('degagements')->first());
    $this->post("/operations/engagement/{$e->id}/annuler", ['motif' => 'Annulation par la plateforme'])->assertRedirect();
    expect(Tenant::pour($this->orgA, fn () => M\Engagement::find($e->id)->statut->value))->toBe('annule')
        ->and(M\JournalAudit::where('organisation_id', $this->orgA)->where('user_id', $super->id)->where('par_administrateur_general', true)->where('objet_type', 'Engagement')->exists())->toBeTrue()
        ->and(M\JournalAudit::where('action', 'entree_organisation')->where('organisation_id', $this->orgA)->exists())->toBeTrue();

    // En changeant d'organisation, les données de la première ne sont plus accessibles.
    $this->delete('/plateforme/organisation-active')->assertRedirect('/plateforme/organisations');
    $this->post("/plateforme/organisations/{$this->orgB}/entrer")->assertRedirect('/tableau-de-bord');
    $this->get("/engagements/{$e->id}")->assertNotFound();
});

it('produit chaque état en Excel et en PDF avec les totaux de l\'écran', function () {
    $user = compte('comptable@demo.test');
    $ptba = Tenant::pour($this->orgA, fn () => M\Ptba::where('code', 'PTBA-DPSE-2026')->value('id'));
    foreach (array_keys(EtatsService::CATALOGUE) as $cle) {
        $url = "/etats/$cle?exercice_id=tous&ptba_id=".(EtatsService::CATALOGUE[$cle][2] ? $ptba : '');
        visiter($this, $user, $url)->assertOk();
        $pdf = visiter($this, $user, $url.'&format=pdf')->assertOk();
        expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
        $xlsx = visiter($this, $user, $url.'&format=xlsx')->assertOk();
        // Le dernier rang du classeur reprend les totaux calculés pour l'écran.
        $etat = Tenant::pour($this->orgA, fn () => app(EtatsService::class)->construire($cle, array_fill_keys(['exercice_id', 'direction_id', 'source_id', 'bailleur_id', 'element_id', 'rattachement', 'pip', 'date_du', 'date_au'], null) + ['ptba_id' => EtatsService::CATALOGUE[$cle][2] ? $ptba : null]));
        if ($etat->totaux) {
            $reader = new Reader;
            $reader->open($xlsx->baseResponse->getFile()->getPathname());
            $derniere = [];
            foreach ($reader->getSheetIterator() as $feuille) {
                foreach ($feuille->getRowIterator() as $row) {
                    $derniere = $row->toArray();
                }
            }
            $reader->close();
            foreach ($etat->colonnes as $i => [$_, $type]) {
                if ($type === 'montant' && is_numeric($etat->totaux[$i] ?? null)) {
                    expect(number_format((float) $derniere[$i], 2, '.', ''))->toBe($etat->totaux[$i], "$cle, colonne $i");
                }
            }
        }
    }
});
