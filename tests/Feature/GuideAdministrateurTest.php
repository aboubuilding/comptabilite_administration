<?php

use App\Models as M;
use Tests\Support\Monde;

/* Guide de l'administrateur (PDF illustré) : téléchargeable par l'administrateur seulement, téléchargement tracé. */

beforeEach(function () {
    $this->m = Monde::creer();
});

it('permet à l\'administrateur de télécharger le guide PDF, et le trace', function () {
    $this->actingAs($this->m->u['admin']);
    $r = $this->get('/administration/guide')->assertOk();
    expect($r->baseResponse->getFile()->getPathname())->toEndWith('guide-administrateur.pdf')
        ->and(file_get_contents($r->baseResponse->getFile()->getPathname(), false, null, 0, 5))->toBe('%PDF-')
        ->and(filesize(base_path('resources/guides/guide-administrateur.pdf')))->toBeGreaterThan(500_000);
    $this->m->activer();
    expect(M\JournalAudit::where('action', 'telechargement_guide')->count())->toBe(1);
});

it('refuse le guide au directeur et au comptable, et le propose dans le menu de l\'administrateur', function () {
    foreach (['directeur', 'compta'] as $profil) {
        $this->actingAs($this->m->u[$profil])->get('/administration/guide')->assertForbidden();
    }
    $this->actingAs($this->m->u['admin'])->get('/tableau-de-bord')->assertSee('Guide de l\'administrateur');
    $this->actingAs($this->m->u['compta'])->get('/tableau-de-bord')->assertDontSee('Guide de l\'administrateur');
});
