<?php

namespace Modules\Livechat\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Livechat\Models\Chat;

class AgentController extends Controller
{
    public function index(Request $request): View
    {
        $chat = $request->integer('chat') ? Chat::query()->with('messages')->find($request->integer('chat')) : null;

        return view('livechat::index', [
            'open' => Chat::query()->whereNull('closed_at')->latest('updated_at')->limit(100)->get(),
            'closed' => Chat::query()->whereNotNull('closed_at')->latest('closed_at')->limit(20)->get(),
            'chat' => $chat,
        ]);
    }

    public function reply(Request $request, Chat $liveChat): RedirectResponse
    {
        abort_unless($liveChat->closed_at === null, 410);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $liveChat->messages()->create($data + ['user_id' => $request->user()->id]);
        $liveChat->update(['agent_id' => $liveChat->agent_id ?? $request->user()->id]);
        $liveChat->touch();

        return back();
    }

    public function close(Chat $liveChat): RedirectResponse
    {
        $liveChat->update(['closed_at' => $liveChat->closed_at ?? now()]);

        return redirect()->route('livechat.index')->with('status', 'Chat chiusa.');
    }
}
