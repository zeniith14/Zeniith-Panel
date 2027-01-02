<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Modules\Billing\Models\Invoice;
use RuntimeException;
use Tests\Concerns\ConfiguresCompany;
use Tests\TestCase;

class InvoiceControllerTest extends TestCase
{
    use ConfiguresCompany, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureCompany();
    }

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

    public function test_an_invoice_starts_as_a_draft_without_a_number(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        $this->actingAs($admin)->post(route('billing.invoices.store'), [
            'customer_id' => $customer->id,
            'description' => 'Installazione',
            'lines' => [['description' => 'Installazione', 'quantity' => '1', 'unit_price' => '150']],
            'amount' => 1,
            'number' => 'FT-2026/9999',
        ])->assertRedirect(route('billing.invoices.index'));

        $this->assertDatabaseHas('invoices', ['customer_id' => $customer->id, 'amount' => 183, 'status' => 'draft', 'number' => null, 'issued_at' => null]);
    }

    public function test_issuing_assigns_consecutive_numbers_and_locks_the_invoice(): void
    {
        $this->travelTo('2026-05-04 10:00');
        $this->actingAs(User::factory()->create(['role' => 'root']));
        [$first, $second] = Invoice::factory()->draft()->count(2)->create()->all();

        $this->get(route('billing.invoices.index'))->assertOk()->assertSee('Emetti la fattura FT-2026/0001')->assertSee('È la prima fattura numerata dal pannello');
        $this->post(route('billing.invoices.payments.store', $first), ['amount' => 1, 'paid_at' => '2026-05-04'])->assertForbidden();
        $this->post(route('billing.invoices.issue', $first))->assertRedirect()->assertSessionHas('status', 'Fattura FT-2026/0001 emessa.');
        $this->post(route('billing.invoices.issue', $first))->assertForbidden();
        $this->post(route('billing.invoices.issue', $second))->assertRedirect();

        $first->refresh();
        $this->assertSame(['FT-2026/0001', 'unpaid'], [$first->number, $first->status]);
        $this->assertSame('FT-2026/0002', $second->refresh()->number);

        $this->delete(route('billing.invoices.destroy', $first))->assertForbidden();
        $this->post(route('billing.invoices.cancel', $first))->assertRedirect();
        $this->assertSame(['FT-2026/0001', 'cancelled'], [$first->refresh()->number, $first->status]);
        $this->assertThrows(fn () => $first->update(['number' => 'FT-2026/0009']), LogicException::class);
        $this->assertThrows(fn () => $first->refresh()->update(['amount' => 1]), LogicException::class);
        $this->assertThrows(fn () => $first->refresh()->delete(), LogicException::class);
    }

    public function test_a_failed_issue_does_not_leave_a_gap(): void
    {
        $this->travelTo('2026-05-04 10:00');
        $broken = Invoice::factory()->draft()->create();
        $good = Invoice::factory()->draft()->create();
        Invoice::updated(fn (Invoice $invoice) => $invoice->is($broken) ? throw new RuntimeException('Disco pieno') : null);

        $this->assertThrows(fn () => $broken->issue(), RuntimeException::class);
        $good->issue();

        $this->assertSame([null, 'FT-2026/0001'], [$broken->fresh()->number, $good->number]);
    }

    public function test_the_starting_number_can_be_moved_only_before_the_first_invoice_of_the_period(): void
    {
        $this->travelTo('2026-05-04 10:00');
        $this->actingAs(User::factory()->create(['role' => 'root']));
        $settings = ['prefix' => 'FT', 'pattern' => '{PREFIX}-{YYYY}/{SEQ}', 'padding' => 4, 'reset_policy' => 'yearly'];

        $this->put(route('settings.sequences.update', 'invoice'), [...$settings, 'next_number' => 120])->assertSessionHasNoErrors();
        $invoice = Invoice::factory()->draft()->create();
        $invoice->issue();
        $this->assertSame('FT-2026/0120', $invoice->number);

        $this->put(route('settings.sequences.update', 'invoice'), [...$settings, 'next_number' => 50])->assertSessionHasErrors('next_number', errorBag: 'sequence_invoice');
        $this->get(route('settings.sequences.index'))->assertOk()->assertSee('Il progressivo è bloccato fino al prossimo periodo');
        // Cambiare l'azzeramento non fa ripartire il progressivo.
        $this->put(route('settings.sequences.update', 'invoice'), [...$settings, 'reset_policy' => 'never'])->assertSessionHasNoErrors();
        $next = Invoice::factory()->draft()->create();
        $next->issue();
        $this->assertSame('FT-2026/0121', $next->number);
    }

    public function test_an_unnumbered_draft_can_be_deleted(): void
    {
        $draft = Invoice::factory()->draft()->create();

        $this->actingAs(User::factory()->create(['role' => 'root']))->delete(route('billing.invoices.destroy', $draft))->assertRedirect();

        $this->assertModelMissing($draft);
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

    public function test_invoices_appear_in_the_customer_record_only_with_the_permission(): void
    {
        $customer = Customer::factory()->create();
        $invoice = Invoice::factory()->create([
            'customer_id' => $customer->id, 'number' => null, 'description' => 'Canone gennaio', 'amount' => 1250, 'status' => 'unpaid', 'due_date' => '2020-01-31',
        ]);
        $invoice->payments()->create(['amount' => 50, 'paid_at' => now()]);

        $admin = User::factory()->create(['role' => 'root']);
        $this->actingAs($admin)->get(route('clients.show', $customer))->assertOk()->assertSee('1 scaduta');
        $this->getJson(route('clients.record.show', $customer))
            ->assertJsonFragment(['title' => 'Fattura', 'text' => 'Canone gennaio, 1.250,00 €, scadenza 31/01/2020'])
            ->assertJsonFragment(['title' => 'Pagamento registrato', 'text' => '50,00 €']);

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('clients.view');
        $this->actingAs($viewer)->get(route('clients.show', $customer))->assertOk()->assertDontSee('1 scaduta');
        $this->getJson(route('clients.record.show', $customer))->assertJsonMissing(['title' => 'Pagamento registrato']);
    }
}
