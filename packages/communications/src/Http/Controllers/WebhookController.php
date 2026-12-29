<?php

namespace Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Communications\Jobs\ReceiveWebhookMessage;
use Modules\Communications\Models\Webhook;

/** L'ingresso per i programmi esterni: niente sessione, vale solo la firma. */
class WebhookController extends Controller
{
    /** Di quanto può sbagliare l'orologio di chi chiama, in secondi. */
    private const TOLERANCE = 300;

    public function __invoke(Request $request, string $slug): JsonResponse
    {
        $webhook = Webhook::query()->where('slug', $slug)->where('is_active', true)->first();
        $timestamp = (string) $request->header('X-Timestamp');
        $body = $request->getContent();

        abort_unless(
            $webhook !== null
            && ctype_digit($timestamp) && abs(now()->timestamp - (int) $timestamp) <= self::TOLERANCE
            && strlen($body) <= 100_000
            && hash_equals($webhook->sign($timestamp, $body), (string) $request->header('X-Signature')),
            401,
        );

        $validator = Validator::make((array) json_decode($body, true), [
            'external_id' => ['required', 'string', 'max:500'],
            'from' => ['required', 'string', 'max:190'],
            'name' => ['nullable', 'string', 'max:190'],
            'text' => ['required', 'string', 'max:20000'],
            'sent_at' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Si risponde subito; lo stesso external_id non entra due volte.
        ReceiveWebhookMessage::dispatch($webhook->id, $validator->validated());

        return response()->json(['accepted' => true], 202);
    }
}
