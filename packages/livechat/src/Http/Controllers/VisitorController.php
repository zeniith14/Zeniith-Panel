<?php

namespace Modules\Livechat\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Livechat\Models\Chat;

/** Il visitatore entra nella sua chat solo col token, che è casuale e non indovinabile. */
class VisitorController extends Controller
{
    public function start(): View
    {
        return view('livechat::public.start');
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate(['visitor_name' => ['required', 'string', 'max:150'], 'visitor_email' => ['nullable', 'email', 'max:255'], 'body' => ['required', 'string', 'max:2000'], 'website' => ['prohibited']]);
        $chat = DB::transaction(function () use ($data): Chat {
            $chat = Chat::query()->create(['token' => Str::random(48), 'visitor_name' => $data['visitor_name'], 'visitor_email' => $data['visitor_email'] ?? null]);
            $chat->messages()->create(['body' => $data['body']]);

            return $chat;
        });

        return redirect()->route('chat.show', $chat->token);
    }

    public function show(string $token): View
    {
        return view('livechat::public.chat', ['chat' => $this->chat($token)]);
    }

    public function messages(string $token): JsonResponse
    {
        $chat = $this->chat($token);

        return response()->json([
            'closed' => $chat->closed_at !== null,
            'messages' => $chat->messages->map(fn ($message): array => ['id' => $message->id, 'mine' => $message->user_id === null, 'body' => $message->body]),
        ]);
    }

    public function send(Request $request, string $token): JsonResponse
    {
        $chat = $this->chat($token);
        abort_unless($chat->closed_at === null, 410);
        abort_if($chat->messages()->count() >= 500, 429);
        $chat->messages()->create($request->validate(['body' => ['required', 'string', 'max:2000']]));
        $chat->touch();

        return response()->json(['ok' => true], 201);
    }

    private function chat(string $token): Chat
    {
        return Chat::query()->where('token', $token)->firstOrFail();
    }
}
