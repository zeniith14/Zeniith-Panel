<?php

namespace Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Visibility\RecordVisibility;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Modules\Planning\Mail\WeekShiftsMail;
use Modules\Planning\Models\Shift;
use Modules\Planning\Support\Week;

class PlanningController extends Controller
{
    public function __construct(private readonly Week $week, private readonly RecordVisibility $visibility) {}

    public function index(Request $request): View
    {
        $monday = $this->monday($request);
        $users = $this->users($request);

        $search = $request->validate([
            'free_on' => ['nullable', 'date_format:Y-m-d'],
            'free_from' => ['nullable', 'required_with:free_on', 'date_format:H:i'],
            'free_to' => ['nullable', 'required_with:free_on', 'date_format:H:i', 'after:free_from'],
        ], ['free_to.after' => 'La fine deve venire dopo l’inizio.']);

        return view('planning::index', [
            'monday' => $monday,
            'users' => $users,
            ...$this->week->load($users->modelKeys(), $monday),
            'search' => $search,
            'free' => isset($search['free_on']) ? $this->week->free(
                $users,
                Carbon::parse("{$search['free_on']} {$search['free_from']}"),
                Carbon::parse("{$search['free_on']} {$search['free_to']}"),
            ) : null,
        ]);
    }

    /** Manda a ciascuno i suoi turni della settimana. */
    public function notify(Request $request): RedirectResponse
    {
        $monday = $this->monday($request);
        $users = $this->users($request);
        $shifts = Shift::query()->whereIn('user_id', $users->modelKeys())
            ->where('starts_at', '>=', $monday)->where('starts_at', '<', $monday->copy()->addWeek())
            ->orderBy('starts_at')->get()->groupBy('user_id');

        $people = User::query()->whereKey($shifts->keys())->get();
        foreach ($people as $person) {
            Mail::to($person->email)->send(new WeekShiftsMail($person, $monday, $shifts[$person->id]));
        }

        return back()->with('status', $people->isEmpty() ? 'Nessun turno da comunicare.' : "Turni inviati a {$people->count()} persone.");
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'dates' => ['required', 'array', 'min:1', 'max:7'],
            'dates.*' => ['date_format:Y-m-d', 'distinct'],
            'from' => ['required', 'date_format:H:i'],
            'to' => ['required', 'date_format:H:i', 'after:from'],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['dates.required' => 'Scegli almeno un giorno.', 'to.after' => 'La fine deve venire dopo l’inizio.']);

        abort_unless($this->visibility->allows($request->user(), 'planning', (int) $data['user_id']), 403);

        // Tutti i giorni o nessuno.
        $clash = DB::transaction(function () use ($data): ?string {
            User::query()->whereKey($data['user_id'])->lockForUpdate()->firstOrFail();

            foreach ($data['dates'] as $date) {
                if ($this->week->overlaps((int) $data['user_id'], Carbon::parse("{$date} {$data['from']}"), Carbon::parse("{$date} {$data['to']}"))) {
                    return Carbon::parse($date)->format('d/m');
                }
            }
            foreach ($data['dates'] as $date) {
                Shift::query()->create([
                    'user_id' => $data['user_id'], 'note' => $data['note'] ?? null,
                    'starts_at' => "{$date} {$data['from']}", 'ends_at' => "{$date} {$data['to']}",
                ]);
            }

            return null;
        }, 3);

        if ($clash !== null) {
            return back()->withErrors(['dates' => "Il {$clash} questa persona ha già un turno in quell’orario."])->withInput();
        }

        return back()->with('status', 'Turni assegnati.');
    }

    public function copy(Request $request): RedirectResponse
    {
        $copied = $this->week->copyPrevious($this->users($request)->modelKeys(), $this->monday($request));

        return back()->with('status', $copied === 0 ? 'Niente da copiare.' : "Turni copiati: {$copied}.");
    }

    public function destroy(Request $request, Shift $shift): RedirectResponse
    {
        abort_unless($this->visibility->allows($request->user(), 'planning', $shift->user_id), 403);
        $shift->delete();

        return back()->with('status', 'Turno tolto.');
    }

    private function monday(Request $request): Carbon
    {
        $week = $request->validate(['week' => ['nullable', 'date_format:Y-m-d']])['week'] ?? null;

        return ($week === null ? LocalDate::today() : Carbon::parse($week))->startOfWeek();
    }

    /** @return Collection<int, User> Le persone che chi guarda può vedere. */
    private function users(Request $request): Collection
    {
        $allowed = $this->visibility->userIds($request->user(), 'planning');

        return User::query()->when($allowed !== null, fn ($query) => $query->whereKey($allowed))->orderBy('name')->get(['id', 'name']);
    }
}
