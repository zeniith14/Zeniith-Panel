<?php

namespace Modules\Attendance\Http\Controllers;

use App\Contracts\AgendaSource;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LocalDate;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Attendance\Models\Attendance;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $seesAll = $user->can('attendance.view') || $user->can('attendance.manage');
        [$month, $from, $to] = $this->month($request);
        $userId = $seesAll && $request->filled('user_id') ? $request->integer('user_id') : ($seesAll ? null : $user->id);

        $rows = Attendance::query()->with('user:id,name')
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->whereBetween('check_in', [$from, $to])
            ->orderByDesc('check_in')->get();

        return view('attendance::index', [
            'rows' => $rows,
            'open' => Attendance::query()->where('user_id', $user->id)->whereNull('check_out')->latest('check_in')->first(),
            'totals' => $rows->groupBy('user_id')->map(fn ($group): array => ['name' => $group->first()->user->name, 'minutes' => $group->sum(fn (Attendance $row) => $row->minutes())])->sortBy('name'),
            'month' => $month,
            'seesAll' => $seesAll,
            'userId' => $userId,
            'users' => $seesAll ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    /** Un solo tasto: entra se sei fuori, esci se sei dentro. */
    public function toggle(Request $request): RedirectResponse
    {
        $message = DB::transaction(function () use ($request): string {
            // Il blocco sull'utente impedisce due entrate da un doppio click.
            User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $open = Attendance::query()->where('user_id', $request->user()->id)->whereNull('check_out')->latest('check_in')->first();

            if ($open !== null) {
                $open->update(['check_out' => now()]);

                return 'Uscita registrata.';
            }

            Attendance::query()->create(['user_id' => $request->user()->id, 'check_in' => now()]);

            return 'Entrata registrata.';
        });

        return back()->with('status', $message);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request) + $request->validate(['user_id' => ['required', 'exists:users,id']]);
        Attendance::query()->create($data + ['edited_by_id' => $request->user()->id]);

        return back()->with('status', 'Timbratura inserita.');
    }

    public function update(Request $request, Attendance $attendance): RedirectResponse
    {
        $attendance->update($this->validated($request) + ['edited_by_id' => $request->user()->id]);

        return back()->with('status', 'Timbratura corretta.');
    }

    public function destroy(Attendance $attendance): RedirectResponse
    {
        $attendance->delete();

        return back()->with('status', 'Timbratura eliminata.');
    }

    /** Il riepilogo del mese per il consulente del lavoro: una riga per persona e giorno. */
    public function export(Request $request): StreamedResponse
    {
        [$month, $from, $to] = $this->month($request);
        $rows = Attendance::query()->with('user:id,name')->whereNotNull('check_out')->whereBetween('check_in', [$from, $to])->get()
            ->groupBy(fn (Attendance $row): string => $row->user->name.'|'.$row->check_in->toDisplayTimezone()->format('Y-m-d'))
            ->sortKeys();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Persona', 'Giorno', 'Ore'], ';', '"', '');
            foreach ($rows as $key => $group) {
                [$name, $day] = explode('|', $key);
                // Un nome che comincia con = + - @ in un foglio di calcolo diventerebbe una formula.
                $name = preg_match('/^[=+\-@]/', $name) ? "'".$name : $name;
                fputcsv($out, [$name, $day, number_format($group->sum(fn (Attendance $row) => $row->minutes()) / 60, 2, ',', '')], ';', '"', '');
            }
            fclose($out);
        }, "presenze-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Una riga per persona: giorni e ore timbrate, giorni di assenza lavorativi
     * (ferie, permessi... dai moduli che li segnano in agenda). Non calcola la
     * busta paga: è il riepilogo da dare a chi la prepara.
     */
    public function payroll(Request $request): StreamedResponse
    {
        [$month, $from, $to] = $this->month($request);
        $users = User::query()->orderBy('name')->get(['id', 'name']);
        $worked = Attendance::query()->whereNotNull('check_out')->whereBetween('check_in', [$from, $to])->get()->groupBy('user_id');
        $first = Carbon::parse("{$month}-01");
        $last = $first->copy()->endOfMonth();
        $absences = [];
        foreach (app()->tagged(AgendaSource::class) as $source) {
            foreach ($source->entries($users->pluck('id')->all(), $first, $last) as $entry) {
                if (! ($entry['absence'] ?? false)) {
                    continue;
                }
                for ($day = $entry['starts_at']->copy()->startOfDay()->max($first); $day->lte($entry['ends_at']) && $day->lte($last); $day = $day->addDay()) {
                    if ($day->isWeekday()) {
                        $absences[$entry['user_id']][$day->toDateString()] = $entry['label'];
                    }
                }
            }
        }

        return response()->streamDownload(function () use ($users, $worked, $absences): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Persona', 'Giorni timbrati', 'Ore', 'Giorni di assenza', 'Dettaglio assenze'], ';', '"', '');
            $safe = fn (string $text): string => preg_match('/^[=+\-@]/', $text) ? "'".$text : $text;
            foreach ($users as $user) {
                $rows = $worked->get($user->id, collect());
                $days = $absences[$user->id] ?? [];
                if ($rows->isEmpty() && $days === []) {
                    continue;
                }
                ksort($days);
                fputcsv($out, [
                    $safe($user->name),
                    $rows->map(fn (Attendance $row) => $row->check_in->toDisplayTimezone()->toDateString())->unique()->count(),
                    number_format($rows->sum(fn (Attendance $row) => $row->minutes()) / 60, 2, ',', ''),
                    count($days),
                    $safe(collect($days)->map(fn (string $label, string $day) => Carbon::parse($day)->format('d/m').' '.$label)->implode(', ')),
                ], ';', '"', '');
            }
            fclose($out);
        }, "riepilogo-paghe-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{string, CarbonInterface, CarbonInterface} mese e suoi estremi in UTC */
    private function month(Request $request): array
    {
        $value = (string) $request->query('month');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : LocalDate::today()->format('Y-m');
        $start = Carbon::parse("{$month}-01", config('app.display_timezone'));

        return [$month, $start->copy()->utc(), $start->copy()->endOfMonth()->utc()];
    }

    /**
     * Gli orari si scrivono nel fuso di chi usa il pannello e si salvano in UTC.
     *
     * @return array{check_in: Carbon, check_out: Carbon|null, note: string|null}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'check_in' => ['required', 'date'],
            'check_out' => ['nullable', 'date', 'after:check_in'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['check_out.after' => 'L\'uscita deve venire dopo l\'entrata.']);
        $utc = fn (string $value): Carbon => Carbon::parse($value, config('app.display_timezone'))->utc();

        return ['check_in' => $utc($data['check_in']), 'check_out' => filled($data['check_out'] ?? null) ? $utc($data['check_out']) : null, 'note' => $data['note'] ?? null];
    }
}
