<?php

namespace Modules\Helpdesk\Http\Controllers;

use App\Contracts\AiAssistant;
use App\Exceptions\AiUnavailable;
use App\Http\Controllers\Controller;
use App\Support\Ai\BackgroundAnswer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Support\TicketPrompt;

/** Riassunto e bozza di risposta: solo proposte, nel ticket non si salva nulla. */
class TicketAiController extends Controller
{
    public function __construct(private readonly BackgroundAnswer $answers) {}

    public function store(Request $request, Ticket $ticket, string $task): JsonResponse
    {
        abort_unless(app()->bound(AiAssistant::class) && app(AiAssistant::class)->isReady(), 404);

        $assistant = app(AiAssistant::class);
        $user = $request->user();

        try {
            $id = $this->answers->start($user, fn (): string => $assistant->write(
                TicketPrompt::instructions($task), TicketPrompt::material($ticket, $task), "ticket_{$task}", $user, $ticket,
            ));
        } catch (AiUnavailable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['answer' => $id], 202);
    }

    public function show(Request $request, Ticket $ticket, string $answer): JsonResponse
    {
        return response()->json($this->answers->find($answer, $request->user()) ?? abort(404));
    }
}
