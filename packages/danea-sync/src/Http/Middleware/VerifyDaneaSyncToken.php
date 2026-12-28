<?php

namespace Modules\DaneaSync\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protegge gli endpoint di sync Danea con un bearer token statico
 * (DANEA_SYNC_TOKEN in .env), pensato per lo script Python esterno
 * di importazione. Non è OAuth/Sanctum: è un segreto condiviso
 * machine-to-machine, sufficiente per questa fase del progetto.
 */
class VerifyDaneaSyncToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('danea-sync.sync_token');
        $provided = (string) $request->bearerToken();

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 401);
        }

        return $next($request);
    }
}
