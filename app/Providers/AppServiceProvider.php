<?php

namespace App\Providers;

use App\Contracts\Dossier;
use App\Repositories\Eloquent\CreditRepository;
use App\Repositories\Eloquent\SituationRepository;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Support\Tenancy\Tenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public array $bindings = [
        CreditRepositoryInterface::class => CreditRepository::class,
        SituationRepositoryInterface::class => SituationRepository::class,
    ];

    public function boot(): void
    {
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());
        Paginator::useBootstrapFive();
        Password::defaults(fn () => Password::min(10)->letters()->mixedCase()->numbers());

        // « module.action » : une permission, évaluée avec la direction du modèle éventuel.
        Gate::before(function ($user, string $capacite, array $arguments = []) {
            if (! str_contains($capacite, '.')) {
                return null;
            }
            $objet = $arguments[0] ?? null;
            $direction = match (true) {
                is_int($objet) => $objet,
                $objet instanceof Dossier => $objet->directionDossier(),
                $objet instanceof Model => $objet->getAttribute('direction_id'),
                default => null,
            };

            return $user->peut($capacite, $direction);
        });

        Blade::directive('montant', fn ($e) => "<?php echo e(\\App\\Support\\Argent::format($e)); ?>");
        Blade::directive('nombre', fn ($e) => "<?php echo e(\\App\\Support\\Argent::format($e, false)); ?>");
        Blade::directive('taux', fn ($e) => "<?php echo e(\\App\\Support\\Argent::formatTaux($e)); ?>");
        Blade::directive('date', fn ($e) => "<?php echo e(($e)?->format('d/m/Y') ?? '—'); ?>");

        RateLimiter::for('connexion', fn (Request $r) => Limit::perMinute(5)->by(mb_strtolower((string) $r->input('email')).'|'.$r->ip()));
        RateLimiter::for('inscription', fn (Request $r) => Limit::perHour(10)->by($r->ip()));

        // Un worker traite des jobs de plusieurs organisations : le contexte ne doit pas survivre à un job.
        Event::listen(JobProcessed::class, function (JobProcessed $e) {
            if ($e->connectionName !== 'sync') {
                Tenant::oublier();
            }
        });
    }
}
