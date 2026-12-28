<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consente l'accesso solo al superutente fisso ("root"). Riservato alle
 * rotte che nessuna "azione" personalizzata deve mai poter sbloccare (es.
 * Gestione utenti, creazione delle azioni stesse) - altrimenti un utente
 * potrebbe assegnarsi/farsi assegnare più potere di quanto un root voglia
 * davvero concedere. Va sempre usato DOPO 'auth' (diamo per scontato che
 * $request->user() esista già).
 *
 * Un utente autenticato ma non root riceve un 403, non un redirect al login.
 */
class EnsureUserIsRoot
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isRoot()) {
            abort(403, 'Questa sezione è riservata al superutente (root).');
        }

        return $next($request);
    }
}
