<?php

namespace Modules\Projects\Http\Controllers;

use App\Contracts\InvoiceDrafter;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Visibility\RecordVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\TimeEntry;
use Modules\Projects\Support\TimeBilling;
use Modules\Projects\Support\WorkOrderHours;

/** Ore per persona e per progetto, e fatturazione a ore. */
class TimeReportController extends Controller
{
    public function __construct(private readonly RecordVisibility $visibility, private readonly TimeBilling $billing, private readonly WorkOrderHours $workOrders) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $from = $filters['from'] ?? LocalDate::today()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? LocalDate::today()->endOfMonth()->toDateString();
        $this->billing->releaseDeletedInvoices();

        $ids = $this->visibility->userIds($user, 'timesheets');
        $totals = TimeEntry::query()
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('user_id', $ids))
            ->whereDate('worked_on', '>=', $from)->whereDate('worked_on', '<=', $to)
            ->selectRaw('user_id, project_id, sum(hours) as hours, sum(case when billable then hours else 0 end) as billable_hours')
            ->groupBy('user_id', 'project_id')->get()->toBase();

        $interventions = $this->workOrders->between($ids, $from, $to)->groupBy('user_id')->map(fn (Collection $rows): float => (float) $rows->sum('hours'));
        $people = User::query()->whereKey($totals->pluck('user_id')->merge($interventions->keys())->unique())->pluck('name', 'id');
        $projects = Project::query()->whereKey($totals->pluck('project_id')->unique())->get()->keyBy('id');
        $group = fn (string $key, callable $label): Collection => $totals->groupBy($key)->map(fn (Collection $rows, int $id): array => [
            'label' => $label($id),
            'hours' => $rows->sum(fn ($row) => (float) $row->hours),
            'billable' => $rows->sum(fn ($row) => (float) $row->billable_hours),
        ])->sortBy('label')->values();

        $canInvoice = $user->can('timesheets.invoice') && app()->bound(InvoiceDrafter::class);

        return view('projects::timesheets.report', [
            'from' => $from,
            'to' => $to,
            'byPerson' => $group('user_id', fn (int $id): string => $people[$id]),
            'interventions' => $interventions->map(fn (float $hours, int $id): array => ['label' => $people[$id] ?? '', 'hours' => $hours])->sortBy('label')->values(),
            'byProject' => $group('project_id', fn (int $id): string => "{$projects[$id]->number} {$projects[$id]->name}"),
            // Tutte le ore ancora da fatturare, di qualunque periodo e persona.
            'toBill' => $canInvoice ? Project::query()->whereNotNull('customer_id')->where('hourly_rate', '>', 0)
                ->withSum(['timeEntries as unbilled_hours' => fn (Builder $q) => $q->where('billable', true)->whereNull('invoice_id')], 'hours')
                ->with('customer:id,name')->orderBy('name')->get()->filter(fn (Project $p): bool => (float) $p->unbilled_hours > 0) : collect(),
        ]);
    }

    public function invoice(Project $project): RedirectResponse
    {
        $this->billing->releaseDeletedInvoices();

        try {
            $this->billing->invoice($project);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        return back()->with('status', "Bozza di fattura per {$project->number} creata: la trovi in Fatturazione.");
    }
}
