<?php

namespace Modules\Website\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Website\Models\Message;
use Modules\Website\Models\Page;

class WebsiteController extends Controller
{
    public function index(): View
    {
        return view('website::index', [
            'pages' => Page::query()->orderBy('kind')->latest()->orderByDesc('id')->get(),
            'messages' => Message::query()->latest()->orderByDesc('id')->limit(100)->get(),
        ]);
    }

    public function save(Request $request, ?Page $sitePage = null): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['page', 'post'])],
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:100000'],
        ]) + ['in_menu' => $request->boolean('in_menu'), 'is_published' => $request->boolean('is_published')];
        if ($data['is_published']) {
            $data['published_at'] = $sitePage?->published_at ?? now();
        }

        if ($sitePage?->exists) {
            $sitePage->update($data);
        } else {
            // "blog" e "contatti" sono indirizzi del sito: una pagina non li può occupare.
            $slug = Str::slug($data['title']) ?: 'pagina';
            $taken = in_array($slug, ['blog', 'contatti'], true) || Page::query()->where('slug', $slug)->exists();
            Page::query()->create($data + ['slug' => $taken ? $slug.'-'.Str::lower(Str::random(6)) : $slug]);
        }

        return back()->with('status', 'Salvato.');
    }

    public function destroy(Page $sitePage): RedirectResponse
    {
        $sitePage->delete();

        return back()->with('status', 'Eliminato.');
    }

    public function read(Message $siteMessage): RedirectResponse
    {
        $siteMessage->update(['read_at' => now()]);

        return back()->with('status', 'Segnato come letto.');
    }
}
