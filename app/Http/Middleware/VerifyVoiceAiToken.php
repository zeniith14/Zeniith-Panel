<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protegge gli endpoint /api/voice/* con un bearer token statico
 * (VOICE_AI_TOKEN in .env), consumato dalla Voice API di GUI-CHIAMATE.
 * Stesso schema di gli altri endpoint per script: segreto machine-to-machine,
 * indipendente dagli altri token.
 */
class VerifyVoiceAiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.voice_ai.token');
        $provided = (string) $request->bearerToken();

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 401);
        }

        return $next($request);
    }
}
