<?php

use App\Models as M;
use Tests\Support\Monde;

/* Guides illustrés (PDF) : chacun selon les permissions, téléchargement tracé. */

beforeEach(function () {
    $this->m = Monde::creer();
});

it('donne à chaque profil son guide, l\'administrateur les ayant tous, et trace le téléchargement', function () {
    $acces = ['admin' => ['administrateur', 'comptable', 'directeur'], 'compta' => ['comptable'], 'directeur' => ['directeur']];
    foreach ($acces as $utilisateur => $permis) {
        foreach (['administrateur', 'comptable', 'directeur'] as $guide) {
            $r = $this->actingAs($this->m->u[$utilisateur])->get("/guides/$guide");
            if (! in_array($guide, $permis, true)) {
                $r->assertForbidden();

                continue;
            }
            $fichier = $r->assertOk()->assertDownload("guide-$guide-ptba.pdf")->baseResponse->getFile()->getPathname();
            expect(file_get_contents($fichier, false, null, 0, 5))->toBe('%PDF-')->and(filesize($fichier))->toBeGreaterThan(300_000);
        }
    }
    $this->m->activer();
    expect(M\JournalAudit::where('action', 'telechargement_guide')->count())->toBe(5);
});

it('ne propose dans le menu que les guides permis', function () {
    $this->actingAs($this->m->u['compta'])->get('/tableau-de-bord')->assertSee('Guide du comptable')
        ->assertDontSee('Guide du directeur')->assertDontSee('Guide de l\'administrateur');
    $this->actingAs($this->m->u['directeur'])->get('/tableau-de-bord')->assertSee('Guide du directeur')->assertDontSee('Guide du comptable');
    $this->actingAs($this->m->u['compta'])->get('/guides/inconnu')->assertNotFound();
});
