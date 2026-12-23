<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** En-têtes de sécurité posés sur toutes les réponses web. */
class SecurityHeaders
{
    /** Aucun script extérieur ni écrit dans la page. « unsafe-inline » ne concerne que les styles, posés par les composants. */
    private const POLICY = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-src 'self' blob:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN'); // la visionneuse de pièces s'affiche dans un cadre du même site
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($this->needsPolicy($response)) {
            $response->headers->set('Content-Security-Policy', self::POLICY);
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    /** Pages HTML seulement. En développement, le serveur Vite et l'écran d'erreur détaillé de Laravel ont besoin de scripts extérieurs. */
    private function needsPolicy(Response $response): bool
    {
        return str_starts_with((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')
            && ! Vite::isRunningHot()
            && ! (config('app.debug') && $response->getStatusCode() >= 500);
    }
}
