<?php

namespace Modules\Events\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Events\Models\Event;
use Modules\Events\Models\Registration;

class EventController extends Controller
{
    public function index(): View
    {
        return view('events::index', [
            'events' => Event::query()->withCount(['registrations as taken_count' => fn ($query) => $query->where('status', '!=', 'cancelled')])->orderByDesc('starts_at')->paginate(25),
        ]);
    }

    public function show(Event $event): View
    {
        return view('events::show', ['event' => $event->load(['registrations' => fn ($query) => $query->orderBy('name')])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $slug = Str::slug($data['name']) ?: 'evento';
        $event = Event::query()->create($data + ['slug' => Event::query()->where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(6)) : $slug]);

        return redirect()->route('events.show', $event->id)->with('status', 'Evento creato.');
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $event->update($this->validated($request));

        return back()->with('status', 'Evento salvato.');
    }

    public function registration(Request $request, Event $event, int $registration): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Registration::STATUSES))]]);
        $event->registrations()->findOrFail($registration)->update($data);

        return back()->with('status', 'Iscrizione aggiornata.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'location' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ], ['ends_at.after' => 'La fine deve venire dopo l’inizio.']) + ['is_published' => $request->boolean('is_published')];
    }
}
