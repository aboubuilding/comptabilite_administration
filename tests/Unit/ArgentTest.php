<?php

use App\Support\Argent;

it('calcule en décimal exact', function () {
    expect(Argent::plus('0.10', '0.20'))->toBe('0.30')
        ->and(Argent::somme(array_fill(0, 1000, '0.01')))->toBe('10.00')
        ->and(Argent::moins('9999999999999999.99', '0.01'))->toBe('9999999999999999.98')
        ->and(Argent::egal('100000000', '100000000.00'))->toBeTrue();
});

it('affiche un tiret quand le dénominateur est nul', function () {
    expect(Argent::taux('10', '0'))->toBeNull()
        ->and(Argent::formatTaux(null))->toBe('—')
        ->and(Argent::taux('1', '3'))->toBe('33.33')
        ->and(Argent::taux('2', '3'))->toBe('66.67');
});

it('normalise les saisies françaises et refuse le reste', function () {
    expect(Argent::normaliser('40 000 000,50'))->toBe('40000000.50')
        ->and(Argent::normaliser("1\u{202F}000 FCFA"))->toBe('1000.00')
        ->and(Argent::normaliser('12,345'))->toBeNull()
        ->and(Argent::normaliser('1e5'))->toBeNull()
        ->and(Argent::normaliser('abc'))->toBeNull()
        ->and(Argent::format('1234567.00'))->toBe('1 234 567 FCFA')
        ->and(Argent::format('-1500.50', false))->toBe('-1 500,50');
});
