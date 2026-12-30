<?php

namespace Modules\Forum\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Forum\Models\Topic;

class ForumController extends Controller
{
    public function index(): View
    {
        return view('forum::index', [
            'topics' => Topic::query()->with('replies')->orderBy('is_approved')->latest()->orderByDesc('id')->paginate(20),
        ]);
    }

    public function topic(Request $request, Topic $forumTopic): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'close', 'open', 'delete'])]]);
        match ($data['action']) {
            'approve' => $forumTopic->update(['is_approved' => true]),
            'close' => $forumTopic->update(['is_closed' => true]),
            'open' => $forumTopic->update(['is_closed' => false]),
            'delete' => $forumTopic->delete(),
        };

        return back()->with('status', 'Discussione aggiornata.');
    }

    public function answer(Request $request, Topic $forumTopic): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $forumTopic->replies()->create($data + ['author_name' => $request->user()->name, 'user_id' => $request->user()->id, 'is_approved' => true]);

        return back()->with('status', 'Risposta pubblicata.');
    }

    public function reply(Request $request, Topic $forumTopic, int $reply): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'solution', 'delete'])]]);
        $found = $forumTopic->replies()->findOrFail($reply);
        match ($data['action']) {
            'approve' => $found->update(['is_approved' => true]),
            'solution' => $forumTopic->update(['solution_id' => $found->id]),
            'delete' => $found->delete(),
        };

        return back()->with('status', 'Risposta aggiornata.');
    }
}
