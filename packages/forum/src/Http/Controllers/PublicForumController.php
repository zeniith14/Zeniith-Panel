<?php

namespace Modules\Forum\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Forum\Models\Topic;

class PublicForumController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));

        return view('forum::public.index', [
            'topics' => Topic::query()->where('is_approved', true)->withCount(['replies' => fn ($query) => $query->where('is_approved', true)])
                ->when($search !== '', fn ($query) => $query->whereLike('title', "%{$search}%"))->latest()->orderByDesc('id')->paginate(20)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function show(int $topic): View
    {
        $found = Topic::query()->where('is_approved', true)->findOrFail($topic);

        return view('forum::public.show', ['topic' => $found, 'replies' => $found->replies()->where('is_approved', true)->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:5000'], 'author_name' => ['required', 'string', 'max:150'], 'website' => ['prohibited']]);
        Topic::query()->create($data + ['is_approved' => false]);

        return back()->with('status', 'Domanda inviata: comparirà dopo l’approvazione.');
    }

    public function reply(Request $request, int $topic): RedirectResponse
    {
        $found = Topic::query()->where('is_approved', true)->where('is_closed', false)->findOrFail($topic);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'author_name' => ['required', 'string', 'max:150'], 'website' => ['prohibited']]);
        $found->replies()->create($data + ['is_approved' => false]);

        return back()->with('status', 'Risposta inviata: comparirà dopo l’approvazione.');
    }
}
