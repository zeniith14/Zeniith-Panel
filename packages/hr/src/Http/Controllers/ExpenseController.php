<?php

namespace Modules\Hr\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Hr\Models\Employee;
use Modules\Hr\Models\ExpenseCategory;
use Modules\Hr\Models\ExpenseItem;
use Modules\Hr\Models\ExpenseReport;
use Modules\Hr\Support\HrDefaults;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        HrDefaults::ensureSeeded();

        $user = $request->user();
        $myEmployee = Employee::query()->where('user_id', $user->id)->first();
        $canViewAll = $user->can('hr.approve_expenses') || $user->can('hr.manage');

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(ExpenseReport::STATUSES))],
            'customer_id' => ['nullable', 'integer'],
        ]);

        $query = ExpenseReport::query()->with(['employee:id,first_name,last_name,code', 'customer:id,name'])->withCount('items');

        if (! $canViewAll) {
            if ($myEmployee === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('employee_id', $myEmployee->id);
            }
        }

        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        if ($filters['customer_id'] ?? null) {
            $query->where('customer_id', $filters['customer_id']);
        }

        $reports = $query->latest('id')->paginate(20)->withQueryString();

        $selectableEmployees = $canViewAll
            ? Employee::query()->where('status', 'active')->orderBy('last_name')->get()
            : collect($myEmployee ? [$myEmployee] : []);

        return view('hr::expenses.index', [
            'reports' => $reports,
            'myEmployee' => $myEmployee,
            'employees' => $selectableEmployees,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'canViewAll' => $canViewAll,
            'currentStatus' => $filters['status'] ?? '',
            'statuses' => ExpenseReport::STATUSES,
        ]);
    }

    public function store(Request $request, SequenceGenerator $sequences): RedirectResponse
    {
        HrDefaults::ensureSeeded();

        $user = $request->user();
        $myEmployee = Employee::query()->where('user_id', $user->id)->first();
        $canForOthers = $user->can('hr.manage') || $user->can('hr.approve_expenses');

        $data = $request->validate([
            'employee_id' => [$canForOthers ? 'required' : 'nullable', 'exists:hr_employees,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'title' => ['required', 'string', 'max:200'],
            'period_from' => ['nullable', 'date'],
            'period_to' => ['nullable', 'date', 'after_or_equal:period_from'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $employeeId = $canForOthers && filled($data['employee_id'] ?? null)
            ? (int) $data['employee_id']
            : $myEmployee?->id;

        if ($employeeId === null) {
            return back()->withErrors(['employee_id' => 'Il tuo account non è collegato a una scheda dipendente.']);
        }

        $report = ExpenseReport::query()->create([
            'code' => $sequences->next('expense_report'),
            'employee_id' => $employeeId,
            'customer_id' => $data['customer_id'] ?? null,
            'title' => trim($data['title']),
            'period_from' => $data['period_from'] ?? null,
            'period_to' => $data['period_to'] ?? null,
            'notes' => $data['notes'] ?? null,
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        return redirect()->route('hr.expenses.show', $report)->with('status', "Nota spese {$report->code} creata. Aggiungi le voci di spesa.");
    }

    public function show(Request $request, ExpenseReport $report): View
    {
        HrDefaults::ensureSeeded();
        $this->authorizeReportAccess($request, $report);

        $report->load(['employee', 'customer', 'approver:id,name', 'items.category']);

        $linkedDocuments = Document::query()
            ->whereIn('id', DocumentLink::query()->where('linkable_type', 'expense_report')->where('linkable_id', $report->id)->select('document_id'))
            ->get(['id', 'title', 'number']);

        return view('hr::expenses.show', [
            'report' => $report,
            'categories' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'paymentSources' => ExpenseItem::PAYMENT_SOURCES,
            'linkedDocuments' => $linkedDocuments,
        ]);
    }

    public function storeItem(Request $request, ExpenseReport $report): RedirectResponse
    {
        $this->authorizeReportAccess($request, $report);
        abort_unless($report->isEditable(), 403, 'La nota spese non è più modificabile.');

        $data = $request->validate([
            'category_id' => ['nullable', 'exists:hr_expense_categories,id'],
            'expense_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'payment_source' => ['required', Rule::in(array_keys(ExpenseItem::PAYMENT_SOURCES))],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $receiptPath = null;
        $receiptName = null;
        if ($request->hasFile('receipt')) {
            $file = $request->file('receipt');
            $disk = (string) config('documents.disk', 'local');
            $receiptPath = $file->store("hr/receipts/{$report->id}", $disk);
            $receiptName = $file->getClientOriginalName();
        }

        $report->items()->create([
            'category_id' => $data['category_id'] ?? null,
            'expense_date' => $data['expense_date'],
            'description' => trim($data['description']),
            'amount' => $data['amount'],
            'payment_source' => $data['payment_source'],
            'receipt_path' => $receiptPath,
            'receipt_name' => $receiptName,
        ]);

        $report->recalculateTotal();

        return back()->with('status', 'Voce di spesa aggiunta.');
    }

    public function destroyItem(Request $request, ExpenseReport $report, ExpenseItem $item): RedirectResponse
    {
        $this->authorizeReportAccess($request, $report);
        abort_unless($item->expense_report_id === $report->id, 404);
        abort_unless($report->isEditable(), 403);

        if (filled($item->receipt_path)) {
            Storage::disk((string) config('documents.disk', 'local'))->delete($item->receipt_path);
        }

        $item->delete();
        $report->recalculateTotal();

        return back()->with('status', 'Voce rimossa.');
    }

    public function downloadReceipt(Request $request, ExpenseReport $report, ExpenseItem $item): StreamedResponse
    {
        $this->authorizeReportAccess($request, $report);
        abort_unless($item->expense_report_id === $report->id && filled($item->receipt_path), 404);

        $disk = (string) config('documents.disk', 'local');
        abort_unless(Storage::disk($disk)->exists($item->receipt_path), 404);

        return Storage::disk($disk)->download($item->receipt_path, $item->receipt_name ?: basename($item->receipt_path));
    }

    public function submit(Request $request, ExpenseReport $report): RedirectResponse
    {
        $this->authorizeReportAccess($request, $report);
        abort_unless($report->isEditable(), 403, 'La nota spese è già stata inviata.');
        abort_if($report->items()->count() === 0, 422, 'Aggiungi almeno una voce di spesa prima di inviare.');

        $report->update([
            'status' => 'submitted',
            'submitted_at' => now(),
            'decision_note' => null,
        ]);

        return back()->with('status', 'Nota spese inviata per approvazione.');
    }

    public function decide(Request $request, ExpenseReport $report): RedirectResponse
    {
        abort_unless($report->status === 'submitted', 403, 'La nota spese non è in attesa di approvazione.');
        $this->ensureNotOwnReport($request, $report);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'decision_note' => ['nullable', 'string', 'max:500'],
        ]);

        $report->update([
            'status' => $data['decision'],
            'approver_id' => $request->user()->id,
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        return back()->with('status', $data['decision'] === 'approved' ? 'Nota spese approvata.' : 'Nota spese respinta (il dipendente può modificarla e reinviarla).');
    }

    public function reimburse(Request $request, ExpenseReport $report): RedirectResponse
    {
        abort_unless($report->status === 'approved', 403, 'Solo una nota spese approvata può essere segnata come rimborsata.');
        $this->ensureNotOwnReport($request, $report);

        $data = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:120'],
        ]);

        $report->update([
            'status' => 'reimbursed',
            'reimbursed_at' => now(),
            'payment_reference' => $data['payment_reference'] ?? null,
        ]);

        return back()->with('status', 'Nota spese segnata come rimborsata.');
    }

    private function ensureNotOwnReport(Request $request, ExpenseReport $report): void
    {
        abort_if(
            $report->employee->user_id === $request->user()->id && ! $request->user()->can('hr.manage'),
            403,
            'Non puoi approvare o rimborsare una tua nota spese.',
        );
    }

    private function authorizeReportAccess(Request $request, ExpenseReport $report): void
    {
        $user = $request->user();
        // hr.view dà l'elenco del personale, non le note spese e le ricevute degli altri.
        if ($user->can('hr.approve_expenses') || $user->can('hr.manage')) {
            return;
        }

        abort_unless($report->employee->user_id === $user->id || $report->created_by === $user->id, 403);
    }
}
