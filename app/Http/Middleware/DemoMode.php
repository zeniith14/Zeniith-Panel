<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Nella demo pubblica ogni modifica è rifiutata, salvo quelle elencate qui:
 * una pagina nuova resta chiusa finché qualcuno non la aggiunge.
 */
class DemoMode
{
    private const ALLOWED = [
        'logout', 'notifications.read-all',
        'leads.store', 'leads.update', 'leads.stage', 'leads.activities.store', 'leads.todos.*',
        'todo.store', 'todo.toggle', 'todo.destroy',
        'calendar.store', 'calendar.update', 'calendar.destroy',
        'projects.tasks.store', 'projects.tasks.update', 'projects.tasks.comments.store',
        'timesheets.timer.start', 'timesheets.timer.stop',
        'tickets.store', 'tickets.update', 'tickets.messages.store',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('demo.enabled')) {
            return $next($request);
        }

        abort_if($request->allFiles() !== [], 403, 'Demo: il caricamento di file è disattivato.');

        if ($request->isMethodSafe() || $request->is('login')) {
            return $next($request);
        }

        abort_unless(Str::is(self::ALLOWED, $this->routeName($request)), 403, 'Demo: questa azione è disattivata.');

        return $next($request);
    }

    /** Il middleware è globale: la rotta non è ancora stata scelta. */
    private function routeName(Request $request): string
    {
        try {
            return (string) app('router')->getRoutes()->match(clone $request)->getName();
        } catch (HttpException) {
            return '';
        }
    }
}
