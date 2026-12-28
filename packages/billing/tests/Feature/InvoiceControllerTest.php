<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Models\Invoice;
use Tests\TestCase;

class InvoiceControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_index_lists_invoices(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['name' => 'Cliente Test']);
        Invoice::factory()->create(['customer_id' => $customer->id, 'description' => 'Canone gennaio']);

        $this->actingAs($admin)
            ->get(route('billing.invoices.index'))
            ->assertOk()
            ->assertSee('Cliente Test')
            ->assertSee('Canone gennaio');
    }

    public function test_an_invoice_can_be_created(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        $this->actingAs($admin)->post(route('billing.invoices.store'), [
            'customer_id' => $customer->id,
            'description' => 'Installazione',
            'amount' => 150,
        ])->assertRedirect(route('billing.invoices.index'));

        $this->assertDatabaseHas('invoices', ['customer_id' => $customer->id, 'amount' => 150, 'status' => 'unpaid']);
    }

    public function test_full_payment_marks_invoice_as_paid(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $invoice = Invoice::factory()->create(['amount' => 100]);

        $this->actingAs($admin)->post(route('billing.invoices.payments.store', $invoice), [
            'amount' => 100,
            'paid_at' => now()->format('Y-m-d'),
        ]);

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertNotNull($invoice->paid_at);
    }

    public function test_partial_payment_keeps_invoice_unpaid_with_remaining_balance(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $invoice = Invoice::factory()->create(['amount' => 100]);

        $this->actingAs($admin)->post(route('billing.invoices.payments.store', $invoice), [
            'amount' => 40,
            'paid_at' => now()->format('Y-m-d'),
        ]);

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('60.00', $invoice->balance());
    }

    public function test_an_invoice_with_payments_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $invoice = Invoice::factory()->create(['amount' => 100]);
        $invoice->payments()->create(['amount' => 50, 'paid_at' => now()]);

        $this->actingAs($admin)->delete(route('billing.invoices.destroy', $invoice))->assertForbidden();
    }
}
