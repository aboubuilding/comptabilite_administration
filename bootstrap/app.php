<?php

use App\Http\Middleware\ContexteOrganisation;
use App\Http\Middleware\EntetesSecurite;
use App\Http\Middleware\EspaceOrganisation;
use App\Http\Middleware\JournaliserActions;
use App\Http\Middleware\SuperAdmin;
use App\Support\RegleMetier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // JournaliserActions après ContexteOrganisation : l'organisation est encore connue quand il écrit.
        $middleware->web(append: [ContexteOrganisation::class, JournaliserActions::class, EntetesSecurite::class]);
        // Le contexte doit exister avant la résolution des modèles : un objet étranger donne 404.
        $middleware->prependToPriorityList(SubstituteBindings::class, ContexteOrganisation::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EspaceOrganisation::class);
        $middleware->alias(['organisation' => EspaceOrganisation::class, 'super' => SuperAdmin::class]);
        $middleware->redirectGuestsTo(fn () => route('connexion'));
        $middleware->redirectUsersTo(fn () => route('tableau-de-bord'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(RegleMetier::class);
        $exceptions->render(function (RegleMetier $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'details' => $e->details], 422);
            }

            return back()->withInput($request->except('password'))->with('erreur', $e->getMessage())->with('erreur_details', $e->details);
        });
        $exceptions->render(function (UniqueConstraintViolationException $e, Request $request) {
            report($e);
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Cet enregistrement existe déjà (code, référence ou identifiant en double).'], 422);
            }

            return back()->withInput($request->except('password'))->with('erreur', 'Cet enregistrement existe déjà (code, référence ou identifiant en double).');
        });
    })->create();
