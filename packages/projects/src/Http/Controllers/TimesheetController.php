<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Visibility\RecordVisibility;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\TimeEntry;
use Modules\Projects\Models\Timer;
use Modules\Projects\Support\WorkOrderHours;

/** Il foglio ore settimanale di una persona. */
class TimesheetController extends Controller
{
    public function __construct(private readonly RecordVisibility $visibility, private readonly WorkOrderHours $workOrders) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'week' => ['nullable', 'date_format:Y-m-d'],
            'user' => ['nullable', 'integer'],
            'edit' => ['nullable', 'integer'],
        ]);

        $person = isset($filters['user']) ? User::query()->findOrFail($filters['user']) : $user;
        abort_unless($this->visibility->allows($user, 'timesheets', $person->id), 404);

        $monday = (isset($filters['week']) ? Carbon::parse($filters['week']) : LocalDate::today())->startOfWeek(CarbonInterface::MONDAY);
        $entries = TimeEntry::query()->where('user_id', $person->id)
            ->whereDate('worked_on', '>=', $monday->toDateString())
            ->whereDate('worked_on', '<=', $monday->copy()->addDays(6)->toDateString())
            ->with(['project:id,number,name', 'task:id,title'])
            ->orderBy('worked_on')->orderBy('id')->get();

        $editing = isset($filters['edit']) ? $entries->firstWhere('id', (int) $filters['edit']) : null;
        $ids = $this->visibility->userIds($user, 'timesheets');

        return view('projects::timesheets.index', [
            'person' => $person,
            'people' => User::query()->when($ids !== null, fn (Builder $q) => $q->whereKey($ids))->orderBy('name')->get(['id', 'name']),
            'monday' => $monday,
            'days' => collect(range(0, 6))->map(fn (int $n): Carbon => $monday->copy()->addDays($n)),
            'entries' => $entries,
            'rows' => $entries->groupBy(fn (TimeEntry $entry): string => "{$entry->project_id}-{$entry->project_task_id}"),
            'editing' => $editing !== null && $this->canChange($user, $editing) ? $editing : null,
            'canChange' => fn (TimeEntry $entry): bool => $this->canChange($user, $entry),
            'projects' => Project::query()->whereNotIn('status', ['completed', 'cancelled'])
                ->with('tasks:id,project_id,title,start_date')->orderBy('name')->get(['id', 'number', 'name']),
            'today' => LocalDate::today(),
            'interventions' => $this->workOrders->between([$person->id], $monday->toDateString(), $monday->copy()->addDays(6)->toDateString()),
            'timer' => $person->id === $user->id ? Timer::query()->where('user_id', $user->id)->with(['project:id,name', 'task:id,title'])->first() : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->save(new TimeEntry(['user_id' => $request->user()->id]), $data);

        return $this->back($data['worked_on'], $request->user()->id, 'Ore registrate.');
    }

    public function startTimer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'target' => ['required', 'string', 'regex:/^\d+:\d*$/'],
            'description' => ['nullable', 'string', 'max:500'],
        ], ['target.*' => 'Scegli il progetto.']);
        [$project, $task] = $this->target($data['target']);

        if (Timer::query()->where('user_id', $request->user()->id)->exists()) {
            return back()->withErrors(['timer' => 'C’è già un cronometro acceso: fermalo prima.']);
        }

        Timer::query()->create([
            'user_id' => $request->user()->id,
            'project_id' => $project,
            'project_task_id' => $task,
            'description' => $data['description'] ?? null,
            'started_at' => now(),
        ]);

        return to_route('timesheets.index')->with('status', 'Cronometro avviato.');
    }

    public function stopTimer(Request $request): RedirectResponse
    {
        $timer = Timer::query()->where('user_id', $request->user()->id)->firstOrFail();
        // Al quarto d'ora successivo, come le righe scritte a mano.
        $hours = min(24, max(1, (int) ceil($timer->started_at->diffInMinutes(now()) / 15)) / 4);
        $day = $timer->started_at->setTimezone(config('app.display_timezone'))->toDateString();

        DB::transaction(function () use ($timer, $hours, $day): void {
            $this->save(new TimeEntry(['user_id' => $timer->user_id]), [
                'project_id' => $timer->project_id,
                'project_task_id' => $timer->project_task_id,
                'worked_on' => $day,
                'hours' => number_format($hours, 2, '.', ''),
                'description' => $timer->description,
                'billable' => true,
            ]);
            $timer->delete();
        });

        return $this->back($day, $timer->user_id, 'Ore registrate dal cronometro: controllale e correggi se serve.');
    }

    public function discardTimer(Request $request): RedirectResponse
    {
        Timer::query()->where('user_id', $request->user()->id)->delete();

        return to_route('timesheets.index')->with('status', 'Cronometro annullato.');
    }

    public function update(Request $request, TimeEntry $entry): RedirectResponse
    {
        abort_unless($this->canChange($request->user(), $entry), 403);
        $data = $this->validated($request, $entry);
        $this->save($entry, $data);

        return $this->back($data['worked_on'], $entry->user_id, 'Ore aggiornate.');
    }

    public function destroy(Request $request, TimeEntry $entry): RedirectResponse
    {
        abort_unless($this->canChange($request->user(), $entry), 403);
        $entry->delete();

        return $this->back($entry->worked_on->toDateString(), $entry->user_id, 'Riga eliminata.');
    }

    /** Ognuno corregge le proprie ore; quelle altrui solo con il permesso. Le fatturate non si toccano. */
    private function canChange(User $user, TimeEntry $entry): bool
    {
        if ($entry->invoice_id !== null) {
            return false;
        }

        return $entry->user_id === $user->id
            || ($user->can('timesheets.manage') && $this->visibility->allows($user, 'timesheets', $entry->user_id));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?TimeEntry $entry = null): array
    {
        $data = $request->validate([
            // "progetto:attività" in un solo campo, così funziona anche senza JavaScript.
            'target' => ['required', 'string', 'regex:/^\d+:\d*$/'],
            'worked_on' => ['required', 'date_format:Y-m-d'],
            'hours' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:24'],
            'description' => ['nullable', 'string', 'max:500'],
            'billable' => ['boolean'],
        ], [
            'target.*' => 'Scegli il progetto.',
            'hours.*' => 'Le ore vanno da 0,25 a 24.',
        ]);

        [$project, $task] = $this->target($data['target'], $entry);

        unset($data['target']);

        return [...$data, 'project_id' => $project, 'project_task_id' => $task, 'billable' => $request->boolean('billable')];
    }

    /** @return array{int, int|null} Progetto e attività, controllati. */
    private function target(string $target, ?TimeEntry $entry = null): array
    {
        $open = Rule::exists('projects', 'id')->where(fn ($query) => $query->whereNotIn('status', ['completed', 'cancelled']));
        [$project, $task] = explode(':', $target);
        $sameProject = $entry?->project_id === (int) $project;

        validator(['project' => $project, 'task' => $task ?: null], [
            'project' => ['required', $sameProject ? Rule::exists('projects', 'id') : $open],
            'task' => ['nullable', Rule::exists('project_tasks', 'id')->where('project_id', $project)],
        ], ['project.*' => 'Questo progetto è chiuso o non esiste.', 'task.*' => 'L’attività non è di questo progetto.'])->validate();

        return [(int) $project, $task === '' ? null : (int) $task];
    }

    /** @param  array<string, mixed>  $data */
    private function save(TimeEntry $entry, array $data): void
    {
        DB::transaction(function () use ($entry, $data): void {
            // Blocco sulla persona: due invii insieme non superano le 24 ore.
            User::query()->lockForUpdate()->findOrFail($entry->user_id);
            $already = TimeEntry::query()->where('user_id', $entry->user_id)
                ->whereDate('worked_on', $data['worked_on'])
                ->when($entry->exists, fn (Builder $query) => $query->whereKeyNot($entry->id))
                ->sum('hours');

            if (bccomp(bcadd((string) $already, (string) $data['hours'], 2), '24', 2) > 0) {
                throw ValidationException::withMessages(['hours' => 'In un giorno non possono starci più di 24 ore.']);
            }

            $entry->fill($data)->save();
        });
    }

    private function back(string $day, int $userId, string $status): RedirectResponse
    {
        return to_route('timesheets.index', [
            'week' => Carbon::parse($day)->startOfWeek(CarbonInterface::MONDAY)->toDateString(),
            ...($userId === auth()->id() ? [] : ['user' => $userId]),
        ])->with('status', $status);
    }
}
