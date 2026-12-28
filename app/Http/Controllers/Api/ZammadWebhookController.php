<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncWorkOrderFromZammadJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Riceve dal webhook di Zammad l'id del ticket creato o modificato. */
class ZammadWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $ticketId = $request->integer('ticket_id') ?: $request->integer('ticket.id');

        if ($ticketId < 1) {
            return response()->json(['message' => 'ticket_id mancante.'], 422);
        }

        SyncWorkOrderFromZammadJob::dispatch($ticketId);

        return response()->json(['queued' => true], 202);
    }
}
