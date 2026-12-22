<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Piège à robots : le champ caché « site_web » doit rester vide.
 * Un humain ne le voit pas ; un robot le remplit.
 */
class Honeypot
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->filled('site_web')) {
            abort(422, 'Requête refusée.');
        }

        return $next($request);
    }
}
