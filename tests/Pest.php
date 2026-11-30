<?php

use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\AssertionFailedError;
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
