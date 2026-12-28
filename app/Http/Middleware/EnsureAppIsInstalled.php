<?php

namespace App\Http\Middleware;

use App\Support\InstallationStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applicato globalmente al gruppo "web" (vedi bootstrap/app.php): finché
 * l'app non è installata (database configurato + almeno un root), QUALSIASI
 * richiesta viene rediretta al wizard di installazione - non deve esistere
 * una pagina raggiungibile prima che l'installazione sia completa. Le
 * rotte install.* sono escluse per non creare un loop di redirect.
 */
class EnsureAppIsInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('install.*')) {
            return $next($request);
        }

        if (! InstallationStatus::isInstalled()) {
            return redirect()->route('install.database');
        }

        return $next($request);
    }
}
