<?php

namespace Modules\Hr\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Hr\Models\Department;
use Modules\Hr\Models\Employee;
use Modules\Hr\Models\LeaveAllocation;
use Modules\Hr\Models\LeaveType;
use Modules\Hr\Support\HrDefaults;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        HrDefaults::ensureSeeded();

        $filters = $request->validate([
            'department_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(Employee::STATUSES))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $search = trim((string) ($filters['q'] ?? ''));

        $employees = Employee::query()
            ->with(['department:id,name', 'manager:id,first_name,last_name', 'user:id,name,email'])
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $st) => $q->where('status', $st))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('code', 'like', $like)
                        ->orWhere('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('job_title', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        $departments = Department::query()->withCount('employees')->orderBy('name')->get();

        return view('hr::employees.index', [
            'employees' => $employees,
            'departments' => $departments,
            'filters' => [
                'department_id' => $filters['department_id'] ?? null,
                'status' => $filters['status'] ?? '',
                'q' => $search,
            ],
            'statuses' => Employee::STATUSES,
            'contractTypes' => Employee::CONTRACT_TYPES,
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
            'allEmployees' => Employee::query()->orderBy('last_name')->get(['id', 'first_name', 'last_name']),
        ]);
    }

    public function store(Request $request, SequenceGenerator $sequences): RedirectResponse
    {
        $data = $this->validateEmployee($request);
        $data['code'] = $sequences->next('employee');

        $employee = Employee::query()->create($data);

        return redirect()->route('hr.employees.show', $employee)->with('status', "Dipendente {$employee->fullName()} ({$employee->code}) creato.");
    }

    public function show(Employee $employee): View
    {
        HrDefaults::ensureSeeded();
        $year = LocalDate::today()->year;

        $employee->load([
            'department',
            'manager',
            'directReports',
            'user',
            'leaveRequests.leaveType',
            'expenseReports',
        ]);

        $leaveTypes = LeaveType::query()->where('is_active', true)->orderBy('id')->get();
        $balances = $leaveTypes->filter(fn (LeaveType $t): bool => $t->deducts_balance)
            ->map(fn (LeaveType $t): array => [
                'type' => $t,
                ...$employee->leaveBalance($t, $year),
            ])->values();

        $linkedDocuments = Document::query()
            ->whereIn('id', DocumentLink::query()->where('linkable_type', 'employee')->where('linkable_id', $employee->id)->select('document_id'))
            ->get(['id', 'title', 'number']);

        return view('hr::employees.show', [
            'employee' => $employee,
            'year' => $year,
            'balances' => $balances,
            'leaveTypes' => $leaveTypes,
            'linkedDocuments' => $linkedDocuments,
            'departments' => Department::query()->orderBy('name')->get(),
            'allEmployees' => Employee::query()->where('id', '!=', $employee->id)->orderBy('last_name')->get(['id', 'first_name', 'last_name']),
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
            'statuses' => Employee::STATUSES,
            'contractTypes' => Employee::CONTRACT_TYPES,
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $employee->update($this->validateEmployee($request, $employee));

        return redirect()->route('hr.employees.show', $employee)->with('status', 'Scheda dipendente aggiornata.');
    }

    public function storeAllocation(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:hr_leave_types,id'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'allocated' => ['required', 'numeric', 'min:0', 'max:999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        LeaveAllocation::query()->updateOrCreate(
            [
                'employee_id' => $employee->id,
                'leave_type_id' => $data['leave_type_id'],
                'year' => (int) $data['year'],
            ],
            [
                'allocated' => $data['allocated'],
                'note' => $data['note'] ?? null,
            ],
        );

        return back()->with('status', 'Saldo ferie/permessi aggiornato.');
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:30', 'unique:hr_departments,code'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        Department::query()->create($data);

        return back()->with('status', 'Reparto creato.');
    }

    public function destroyDepartment(Department $department): RedirectResponse
    {
        $department->delete();

        return back()->with('status', 'Reparto eliminato.');
    }

    /** @return array<string, mixed> */
    private function validateEmployee(Request $request, ?Employee $employee = null): array
    {
        return $request->validate([
            'user_id' => ['nullable', 'exists:users,id', Rule::unique('hr_employees', 'user_id')->ignore($employee?->id)],
            'department_id' => ['nullable', 'exists:hr_departments,id'],
            'manager_id' => ['nullable', 'exists:hr_employees,id'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:60'],
            'fiscal_code' => ['nullable', 'string', 'max:20'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'contract_type' => ['required', Rule::in(array_keys(Employee::CONTRACT_TYPES))],
            'hired_at' => ['nullable', 'date'],
            'terminated_at' => ['nullable', 'date'],
            'weekly_hours' => ['required', 'numeric', 'between:1,60'],
            'annual_leave_days' => ['required', 'numeric', 'between:0,120'],
            'annual_rol_hours' => ['required', 'numeric', 'between:0,400'],
            'iban' => ['nullable', 'string', 'max:34'],
            'status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);
    }
}
