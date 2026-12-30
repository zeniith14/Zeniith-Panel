<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Hr\Models\Department;
use Modules\Hr\Models\Employee;
use Modules\Hr\Models\ExpenseItem;
use Modules\Hr\Models\ExpenseReport;
use Modules\Hr\Models\LeaveRequest;
use Modules\Hr\Models\LeaveType;
use Modules\Hr\Support\HrDefaults;
use Tests\TestCase;

class HrWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_employees_departments_and_leave_workflow_with_balance_and_overlap_checks(): void
    {
        HrDefaults::ensureSeeded();
        $this->travelTo('2026-06-10 09:00');

        $hrAdmin = User::factory()->create(['role' => 'root']);
        $staffUser = User::factory()->create(['name' => 'Elena Rinaldi']);
        $staffUser->givePermissionTo('hr.self');

        $this->actingAs($hrAdmin)->post(route('hr.departments.store'), [
            'name' => 'Operazioni',
            'code' => 'OPS',
        ])->assertRedirect();
        $dept = Department::query()->where('code', 'OPS')->sole();

        $this->actingAs($hrAdmin)->post(route('hr.employees.store'), [
            'user_id' => $staffUser->id,
            'department_id' => $dept->id,
            'first_name' => 'Elena',
            'last_name' => 'Rinaldi',
            'email' => 'elena@azienda-test.example',
            'job_title' => 'Tecnico di rete',
            'contract_type' => 'permanent',
            'weekly_hours' => 40,
            'annual_leave_days' => 10,
            'annual_rol_hours' => 32,
            'status' => 'active',
        ])->assertRedirect();

        $employee = Employee::query()->sole();
        $this->assertSame('DIP-00001', $employee->code);

        $ferie = LeaveType::query()->where('code', 'ferie')->sole();

        // Dipendente con solo hr.self non vede la lista generale ma invia la propria richiesta ferie
        $this->actingAs($staffUser)->get(route('hr.employees.index'))->assertForbidden();
        $this->actingAs($staffUser)->get(route('hr.leaves.index'))->assertOk();

        // Richiesta oltre il saldo (12 > 10) viene respinta
        $this->actingAs($staffUser)->post(route('hr.leaves.store'), [
            'leave_type_id' => $ferie->id,
            'start_date' => '2026-08-03',
            'end_date' => '2026-08-18',
            'quantity' => 12,
        ])->assertSessionHasErrors('quantity');

        // Richiesta valida di 5 giorni
        $this->actingAs($staffUser)->post(route('hr.leaves.store'), [
            'leave_type_id' => $ferie->id,
            'start_date' => '2026-08-03',
            'end_date' => '2026-08-07',
            'quantity' => 5,
            'reason' => 'Ferie estive',
        ])->assertRedirect(route('hr.leaves.index'));

        $leave = LeaveRequest::query()->sole();
        $this->assertSame('pending', $leave->status);

        // Sovrapposizione nelle stesse date bloccata
        $this->actingAs($staffUser)->post(route('hr.leaves.store'), [
            'leave_type_id' => $ferie->id,
            'start_date' => '2026-08-05',
            'end_date' => '2026-08-06',
            'quantity' => 2,
        ])->assertSessionHasErrors('start_date');

        // Senza permesso hr.approve_leaves non può approvare la propria richiesta
        $this->actingAs($staffUser)->post(route('hr.leaves.decide', $leave), ['decision' => 'approved'])->assertForbidden();

        // Approvazione manager/HR scala il saldo residuo a 5 giorni
        $this->actingAs($hrAdmin)->post(route('hr.leaves.decide', $leave), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(5.0, $employee->leaveBalance($ferie, 2026)['remaining']);

        // Calendario assenze
        $this->actingAs($hrAdmin)->get(route('hr.leaves.calendar', ['month' => '2026-08']))
            ->assertOk()
            ->assertSee('Elena Rinaldi');
    }

    public function test_expense_report_full_lifecycle_receipts_and_links(): void
    {
        Storage::fake('local');
        HrDefaults::ensureSeeded();
        $this->travelTo('2026-06-15 10:00');

        $admin = User::factory()->create(['role' => 'root']);
        $staffUser = User::factory()->create(['name' => 'Davide Galli']);
        $staffUser->givePermissionTo('hr.self');
        $otherUser = User::factory()->create(['name' => 'Altro Utente']);
        $otherUser->givePermissionTo('hr.self');

        $customer = Customer::factory()->create(['name' => 'Logistica Nord S.r.l.']);
        $employee = Employee::query()->create([
            'code' => 'DIP-00010',
            'user_id' => $staffUser->id,
            'first_name' => 'Davide',
            'last_name' => 'Galli',
            'contract_type' => 'permanent',
            'weekly_hours' => 40,
            'annual_leave_days' => 26,
            'annual_rol_hours' => 32,
            'status' => 'active',
        ]);

        // Il dipendente crea la propria nota spese collegata al cliente
        $this->actingAs($staffUser)->post(route('hr.expenses.store'), [
            'title' => 'Trasferta installazione Torino',
            'customer_id' => $customer->id,
            'period_from' => '2026-06-10',
            'period_to' => '2026-06-12',
        ])->assertRedirect();

        $report = ExpenseReport::query()->sole();
        $this->assertSame('NS-2026/0001', $report->code);

        // Un altro dipendente senza hr.view non può aprire la nota spese altrui
        $this->actingAs($otherUser)->get(route('hr.expenses.show', $report))->assertForbidden();

        // hr.view (responsabili) dà l'elenco del personale, non le note spese altrui
        $lead = User::factory()->create();
        $lead->givePermissionTo('hr.self', 'hr.view');
        $this->actingAs($lead)->get(route('hr.expenses.show', $report))->assertForbidden();

        // Aggiunge 2 voci (una personale con ricevuta, una su carta aziendale)
        $receipt = UploadedFile::fake()->create('ricevuta_hotel.pdf', 120, 'application/pdf');
        $this->actingAs($staffUser)->post(route('hr.expenses.items.store', $report), [
            'expense_date' => '2026-06-11',
            'description' => 'Pernottamento hotel',
            'amount' => '110.50',
            'payment_source' => 'personal',
            'receipt' => $receipt,
        ])->assertRedirect();

        $this->actingAs($staffUser)->post(route('hr.expenses.items.store', $report), [
            'expense_date' => '2026-06-11',
            'description' => 'Carburante flotta',
            'amount' => '45.00',
            'payment_source' => 'company_card',
        ])->assertRedirect();

        $report->refresh();
        $this->assertSame('155.50', (string) $report->total_amount);
        $this->assertSame('110.50', $report->reimbursableTotal());

        $itemWithReceipt = ExpenseItem::query()->whereNotNull('receipt_path')->sole();
        $this->actingAs($staffUser)->get(route('hr.expenses.items.receipt', [$report, $itemWithReceipt]))->assertOk();

        // Invio -> Approvazione -> Rimborso
        $this->actingAs($staffUser)->post(route('hr.expenses.submit', $report))->assertRedirect();
        $this->assertSame('submitted', $report->fresh()->status);

        $this->actingAs($staffUser)->post(route('hr.expenses.decide', $report), ['decision' => 'approved'])->assertForbidden();

        // Nemmeno chi approva le note spese può approvare la propria
        $staffUser->givePermissionTo('hr.approve_expenses');
        $this->actingAs($staffUser)->post(route('hr.expenses.decide', $report), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($admin)->post(route('hr.expenses.decide', $report), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $report->fresh()->status);

        $this->actingAs($admin)->post(route('hr.expenses.reimburse', $report), ['payment_reference' => 'BON-2026-06'])->assertRedirect();
        $this->assertSame('reimbursed', $report->fresh()->status);

        // Collegamenti con altre app: Scheda Cliente + Documenti del core
        $this->actingAs($admin)->getJson(route('clients.record.show', $customer))
            ->assertOk()
            ->assertJsonFragment(['icon' => 'receipt']);

        $doc = Document::factory()->create(['title' => 'Contratto assunzione Davide']);
        $this->actingAs($admin)->post(route('documents.links.store', $doc), [
            'type' => 'employee',
            'code' => 'DIP-00010',
        ])->assertRedirect();
        $this->assertDatabaseHas('document_links', ['document_id' => $doc->id, 'linkable_type' => 'employee', 'linkable_id' => $employee->id]);
    }
}
