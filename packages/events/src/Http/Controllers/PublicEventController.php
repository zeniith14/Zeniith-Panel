<?php

namespace Modules\Events\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Events\Models\Event;
use Modules\Events\Support\Registrations;

class PublicEventController extends Controller
{
    public function show(string $slug): View
    {
        $event = Event::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();

        return view('events::public', ['event' => $event, 'left' => $event->seats === null ? null : max(0, $event->seats - $event->taken())]);
    }

    public function register(Request $request, Registrations $registrations, string $slug): RedirectResponse
    {
        $event = Event::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();
        abort_unless($event->acceptsRegistrations(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'website' => ['prohibited'],
        ]);

        try {
            $registrations->register($event, $data);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['name' => $exception->getMessage()]);
        }

        return back()->with('status', 'Iscrizione registrata, ti aspettiamo.');
    }
}
