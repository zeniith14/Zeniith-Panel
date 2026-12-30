<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ricerche e filtri nell'indirizzo sono testi semplici: scritti come elenco
 * (es. ?q[]=a) farebbero fallire la pagina con un errore 500, quindi si ignorano.
 */
class DropArrayFilters
{
    private const SCALAR = ['q', 'search', 'status', 'filter', 'type', 'from', 'to', 'month', 'week'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::SCALAR as $name) {
            if (is_array($request->query->all()[$name] ?? null)) {
                $request->query->remove($name);
            }
        }

        return $next($request);
    }
}
