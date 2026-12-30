<?php

namespace Modules\Calendar\Http\Controllers;

use App\Contracts\AgendaSource;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Modules\Calendar\Models\Event;

class CalendarController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $team = $user->can('calendar.team');
        $person = $team && $request->integer('user_id') ? User::query()->findOrFail($request->integer('user_id')) : $user;
        $value = (string) $request->query('week');
        $week = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? Carbon::parse($value) : LocalDate::today())->startOfWeek();
        $end = $week->copy()->endOfWeek();

        $entries = [];
        foreach (app()->tagged(AgendaSource::class) as $source) {
            array_push($entries, ...$source->entries([$person->id], $week, $end));
        }

        return view('calendar::index', [
            'week' => $week,
            'today' => LocalDate::today(),
            'days' => collect(range(0, 6))->map(fn (int $offset) => $week->copy()->addDays($offset)),
            'entries' => collect($entries)->sortBy(fn (array $entry) => $entry['starts_at']),
            'own' => Event::query()->with('guests:id,name')->where('owner_id', $user->id)->where('ends_at', '>=', $week)->orderBy('starts_at')->limit(50)->get(),
            'person' => $person,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'team' => $team,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $guests] = $this->validated($request);
        Event::query()->create($data + ['owner_id' => $request->user()->id])->guests()->sync($guests);

        return back()->with('status', 'Impegno aggiunto.');
    }

    public function update(Request $request, Event $calendarEvent): RedirectResponse
    {
        abort_unless($calendarEvent->owner_id === $request->user()->id, 403);
        [$data, $guests] = $this->validated($request);
        $calendarEvent->update($data);
        $calendarEvent->guests()->sync($guests);

        return back()->with('status', 'Impegno aggiornato.');
    }

    public function destroy(Request $request, Event $calendarEvent): RedirectResponse
    {
        abort_unless($calendarEvent->owner_id === $request->user()->id, 403);
        $calendarEvent->delete();

        return back()->with('status', 'Impegno eliminato.');
    }

    /** @return array{array<string, mixed>, list<int>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'location' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'guests' => ['nullable', 'array'],
            'guests.*' => ['integer', 'exists:users,id'],
        ], ['ends_at.after' => 'La fine deve venire dopo l’inizio.']);
        $guests = array_values(array_diff(array_map('intval', $data['guests'] ?? []), [$request->user()->id]));

        return [collect($data)->except('guests')->all() + ['is_private' => $request->boolean('is_private')], $guests];
    }
}
