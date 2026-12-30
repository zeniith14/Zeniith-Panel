<?php

namespace Modules\Website\Http\Controllers;

use App\Contracts\LeadIntake;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Modules\Website\Models\Message;
use Modules\Website\Models\Page;

/** Il sito visto da chi non ha un account: solo ciò che è pubblicato. */
class SiteController extends Controller
{
    public function home(): View
    {
        return view('website::site.home', [
            'menu' => $this->menu(),
            'posts' => Page::query()->where('kind', 'post')->where('is_published', true)->orderByDesc('published_at')->limit(5)->get(),
        ]);
    }

    public function blog(): View
    {
        return view('website::site.blog', [
            'menu' => $this->menu(),
            'posts' => Page::query()->where('kind', 'post')->where('is_published', true)->orderByDesc('published_at')->paginate(10),
        ]);
    }

    public function page(string $slug): View
    {
        return view('website::site.page', ['menu' => $this->menu(), 'page' => Page::query()->where('slug', $slug)->where('is_published', true)->firstOrFail()]);
    }

    public function contact(): View
    {
        return view('website::site.contact', ['menu' => $this->menu()]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'company' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:3000'],
            'consent' => ['accepted'],
            'website' => ['prohibited'],
        ], ['consent.accepted' => 'Serve il consenso per poterti rispondere.']);
        $message = Message::query()->create(collect($data)->only('name', 'email', 'phone', 'company', 'message')->all());
        if (app()->bound(LeadIntake::class)) {
            app(LeadIntake::class)->capture($message->name, $message->email, $message->phone, $message->company, 'Sito web', $message->message);
        }

        return back()->with('status', 'Messaggio ricevuto, ti rispondiamo presto.');
    }

    private function menu(): Collection
    {
        return Page::query()->where('kind', 'page')->where('is_published', true)->where('in_menu', true)->orderBy('title')->get(['title', 'slug']);
    }
}
