<?php

use App\Models\Circuit;
use App\Services\Circuits\CircuitService;
use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Support\Monde;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)
    ->beforeEach(function () {
        Storage::fake('local');
        Tenant::oublier();
    })->in('Feature');

pest()->extend(TestCase::class)->in('Concurrence');

/** La règle métier attendue est bien levée. */
function refuse(callable $traitement, string $extrait = ''): void
{
    try {
        $traitement();
    } catch (RegleMetier|AuthorizationException $e) {
        $message = $e->getMessage().($e instanceof RegleMetier ? ' '.implode(' ', $e->details) : '');
        expect($message)->toContain($extrait);

        return;
    }
    throw new AssertionFailedError('Un refus était attendu'.($extrait ? " (« $extrait »)" : '').'.');
}

/** Publie une version du circuit par défaut avec les réglages donnés par type de phase. */
function reglerCircuit(Monde $m, array $reglages): void
{
    $m->activer();
    $s = app(CircuitService::class);
    $admin = $m->u['admin'];
    $v = $s->nouvelleVersion(Circuit::where('code', 'DEFAUT')->firstOrFail(), $admin);
    foreach ($v->phases()->get() as $p) {
        if (isset($reglages[$p->type])) {
            $s->modifierPhase($p, ['libelle' => $p->libelle, 'type' => $p->type] + $reglages[$p->type], $admin);
        }
    }
    $s->publier($v->fresh(), $admin);
}

function fichierPdf(string $nom = 'piece.pdf'): UploadedFile
{
    $chemin = tempnam(sys_get_temp_dir(), 'pj');
    file_put_contents($chemin, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");

    return new UploadedFile($chemin, $nom, 'application/pdf', null, true);
}
