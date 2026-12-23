<?php

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\EnsureStaffIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);

        $middleware->alias(['staff' => EnsureStaffIsActive::class]);

        // Deux populations : le personnel sous /interne, les candidats partout ailleurs.
        $internal = fn (Request $request) => $request->is('interne', 'interne/*');
        $middleware->redirectGuestsTo(fn (Request $request) => $internal($request) ? route('login') : route('candidat.connexion'));
        $middleware->redirectUsersTo(fn (Request $request) => $internal($request) ? route('dashboard') : route('candidat.tableau'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Une règle métier refusée revient à l'écran précédent avec un message clair.
        $exceptions->render(function (BusinessRuleException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        });

        // Page restée ouverte trop longtemps : on revient au formulaire avec un message, sans perdre la saisie.
        $exceptions->respond(fn (Response $response, Throwable $e, Request $request) => $response->getStatusCode() === 419 && $request->header('X-Inertia')
            ? back(303)->with('error', 'La page est restée ouverte trop longtemps. Elle vient d\'être actualisée : recommencez.')
            : $response);
    })->create();
