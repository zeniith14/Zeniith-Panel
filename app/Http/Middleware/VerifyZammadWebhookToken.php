<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protegge il webhook di Zammad con un bearer token statico
 * (ZAMMAD_WEBHOOK_TOKEN in .env), configurato come header nel webhook.
 */
class VerifyZammadWebhookToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.zammad.webhook_token');
        $provided = (string) $request->bearerToken();

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}
