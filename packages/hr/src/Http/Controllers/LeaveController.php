<?php

namespace Modules\Hr\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Hr\Models\Employee;
use Modules\Hr\Models\LeaveRequest;
use Modules\Hr\Models\LeaveType;
use Modules\Hr\Support\HrDefaults;
use Modules\Hr\Support\WorkingDays;

class LeaveController extends Controller
{
    public function index(Request $request): View
    {
        HrDefaults::ensureSeeded();

        $user = $request->user();
        $myEmployee = Employee::query()->where('user_id', $user->id)->first();
        $canViewAll = $user->can('hr.view') || $user->can('hr.approve_leaves') || $user->can('hr.manage');

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(LeaveRequest::STATUSES))],
            'employee_id' => ['nullable', 'integer'],
        ]);

        $query = LeaveRequest::query()->with(['employee.department', 'leaveType', 'approver:id,name']);

        if (! $canViewAll) {
            if ($myEmployee === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('employee_id', $myEmployee->id);
            }
        } elseif ($filters['employee_id'] ?? null) {
            $query->where('employee_id', $filters['employee_id']);
        }

        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }

        $requests = $query->orderByRaw("case status when 'pending' then 0 else 1 end")
            ->orderByDesc('start_date')
            ->paginate(25)
            ->withQueryString();

        $year = LocalDate::today()->year;
        $leaveTypes = LeaveType::query()->where('is_active', true)->orderBy('id')->get();
        $myBalances = $myEmployee !== null
            ? $leaveTypes->filter(fn (LeaveType $t): bool => $t->deducts_balance)
                ->map(fn (LeaveType $t): array => ['type' => $t, ...$myEmployee->leaveBalance($t, $year)])
                ->values()
            : collect();

        $selectableEmployees = $canViewAll
            ? Employee::query()->where('status', 'active')->orderBy('last_name')->get()
            : collect($myEmployee ? [$myEmployee] : []);

        return view('hr::leaves.index', [
            'requests' => $requests,
            'myEmployee' => $myEmployee,
            'myBalances' => $myBalances,
            'leaveTypes' => $leaveTypes,
            'employees' => $selectableEmployees,
            'canViewAll' => $canViewAll,
            'currentStatus' => $filters['status'] ?? '',
            'currentEmployeeId' => $filters['employee_id'] ?? null,
            'statuses' => LeaveRequest::STATUSES,
            'year' => $year,
        ]);
    }

    public function calendar(Request $request): View
    {
        HrDefaults::ensureSeeded();
        $monthParam = (string) $request->query('month', LocalDate::today()->format('Y-m'));
        $month = preg_match('/^\d{4}-\d{2}$/', $monthParam) ? Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth() : LocalDate::today()->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();

        $approved = LeaveRequest::query()
            ->with(['employee.department', 'leaveType'])
            ->whereIn('status', ['approved', 'pending'])
            ->whereDate('start_date', '<=', $monthEnd)
            ->whereDate('end_date', '>=', $month)
            ->orderBy('start_date')
            ->get();

        return view('hr::leaves.calendar', [
            'month' => $month,
            'prevMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->copy()->addMonth()->format('Y-m'),
            'leaves' => $approved,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        HrDefaults::ensureSeeded();

        $user = $request->user();
        $myEmployee = Employee::query()->where('user_id', $user->id)->first();
        $canForOthers = $user->can('hr.manage') || $user->can('hr.approve_leaves');

        $data = $request->validate([
            'employee_id' => [$canForOthers ? 'required' : 'nullable', 'exists:hr_employees,id'],
            'leave_type_id' => ['required', 'exists:hr_leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:500'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $employeeId = $canForOthers && filled($data['employee_id'] ?? null)
            ? (int) $data['employee_id']
            : $myEmployee?->id;

        if ($employeeId === null) {
            return back()->withErrors(['employee_id' => 'Il tuo account non è collegato a una scheda dipendente. Contatta l\'amministrazione.']);
        }

        // Controllo sovrapposizioni con richieste attive (pending o approved)
        $overlap = LeaveRequest::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $data['end_date'])
            ->whereDate('end_date', '>=', $data['start_date'])
            ->exists();

        if ($overlap) {
            return back()->withErrors(['start_date' => 'Esiste già una richiesta di assenza nelle stesse date per questo dipendente.'])->withInput();
        }

        $type = LeaveType::query()->findOrFail($data['leave_type_id']);

        // Senza quantità i giorni si contano da soli; le ore vanno scritte.
        if (blank($data['quantity'] ?? null)) {
            if ($type->unit === 'hours') {
                return back()->withErrors(['quantity' => 'Indica quante ore di permesso chiedi.'])->withInput();
            }

            $data['quantity'] = WorkingDays::between(Carbon::parse($data['start_date']), Carbon::parse($data['end_date']));

            if ($data['quantity'] === 0) {
                return back()->withErrors(['start_date' => 'Nelle date scelte non ci sono giorni lavorativi.'])->withInput();
            }
        }

        $employee = Employee::query()->findOrFail($employeeId);
        $year = Carbon::parse($data['start_date'])->year;

        if ($type->deducts_balance) {
            $balance = $employee->leaveBalance($type, $year);
            if ((float) $data['quantity'] > ($balance['remaining'] - $balance['pending'])) {
                return back()->withErrors(['quantity' => "Saldo residuo insufficiente ({$balance['remaining']} {$type->unitLabel()} disponibili)."])->withInput();
            }
        }

        $autoApproved = ! $type->requires_approval;

        LeaveRequest::query()->create([
            'employee_id' => $employeeId,
            'leave_type_id' => $type->id,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'quantity' => $data['quantity'],
            'reason' => $data['reason'] ?? null,
            'status' => $autoApproved ? 'approved' : 'pending',
            'approver_id' => $autoApproved ? $user->id : null,
            'decided_at' => $autoApproved ? now() : null,
            'created_by' => $user->id,
        ]);

        return redirect()->route('hr.leaves.index')->with('status', $autoApproved ? 'Assenza registrata e approvata automaticamente.' : 'Richiesta inviata in attesa di approvazione.');
    }

    public function decide(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($leave->status === 'pending', 403, 'Questa richiesta è già stata decisa.');
        abort_if(
            $leave->employee->user_id === $request->user()->id && ! $request->user()->can('hr.manage'),
            403,
            'Non puoi approvare una tua richiesta.',
        );

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'decision_note' => ['nullable', 'string', 'max:500'],
        ]);

        $leave->update([
            'status' => $data['decision'],
            'approver_id' => $request->user()->id,
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        return back()->with('status', $data['decision'] === 'approved' ? 'Richiesta approvata.' : 'Richiesta rifiutata.');
    }

    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $user = $request->user();
        $isOwner = $leave->employee->user_id === $user->id || $leave->created_by === $user->id;
        abort_unless($isOwner || $user->can('hr.approve_leaves') || $user->can('hr.manage'), 403);
        abort_if($leave->status === 'cancelled', 403);

        $leave->update(['status' => 'cancelled']);

        return back()->with('status', 'Richiesta annullata.');
    }
}
