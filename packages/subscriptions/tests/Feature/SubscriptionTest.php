<?php

namespace Tests\Feature;

use App\Events\SubscriptionExpiring;
use App\Events\SubscriptionRenewed;
use App\Events\SubscriptionSuspended;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Models\Invoice;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Support\SubscriptionMetrics;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-15 10:00');
        $this->root = User::factory()->create(['role' => 'root']);
        $this->actingAs($this->root);
    }

    public function test_a_subscription_gets_its_code_and_bills_the_first_period_as_a_draft(): void
    {
        Event::fake([SubscriptionRenewed::class]);
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->post(route('subscriptions.store'), [
            'customer_id' => $customer->id, 'name' => 'Fibra', 'period' => 'monthly', 'start_date' => '2027-03-15',
            'payment_days' => 30, 'notice_days' => 30, 'auto_renew' => '1',
            'lines' => [['description' => 'Canone', 'quantity' => '1', 'unit_price' => '20']],
        ])->assertSessionHasNoErrors();
        $subscription = Subscription::query()->sole();
        $this->assertSame('ABB-00001', $subscription->number);

        $this->artisan('subscriptions:renew', ['--sync' => true])->assertSuccessful();
        $this->artisan('subscriptions:renew', ['--sync' => true])->assertSuccessful();

        $invoice = Invoice::query()->sole();
        $this->assertSame(['draft', null, '24.40'], [$invoice->status, $invoice->number, $invoice->amount]);
        $this->assertSame([$invoice->id, '2027-04-14'], [$subscription->renewals()->sole()->invoice_id, $subscription->renewals()->sole()->period_end->toDateString()]);
        $this->assertSame('2027-04-15', $subscription->refresh()->next_billing_date->toDateString());
        Event::assertDispatchedTimes(SubscriptionRenewed::class, 1);

        foreach ([route('subscriptions.index'), route('subscriptions.show', $subscription), route('subscriptions.edit', $subscription), route('subscriptions.create', ['customer_id' => $customer->id]), route('clients.show', $customer)] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('subscriptions.edit', $subscription))->assertSee('Canone');
        $this->get(route('clients.show', $customer))->assertSee('ABB-00001');
        $this->get(route('clients.record.show', $customer))->assertSee('Abbonamento ABB-00001 rinnovato');
    }

    public function test_the_day_of_the_month_survives_short_months(): void
    {
        $subscription = Subscription::factory()->make(['billing_anchor_day' => 31]);
        $february = $subscription->periodAfter(CarbonImmutable::parse('2027-01-31'));

        $this->assertSame(['2027-02-28', '2027-03-31'], [$february->toDateString(), $subscription->periodAfter($february)->toDateString()]);
    }

    public function test_missed_periods_are_recovered_and_issued_if_asked(): void
    {
        $subscription = Subscription::factory()->priced('10')->create([
            'start_date' => '2027-01-15', 'next_billing_date' => '2027-01-15', 'billing_anchor_day' => 15, 'auto_issue' => true,
        ]);

        $this->artisan('subscriptions:renew', ['--sync' => true]);

        $this->assertSame(3, $subscription->renewals()->count());
        $this->assertSame(3, Invoice::query()->whereNotNull('number')->count());
    }

    public function test_without_auto_renewal_it_bills_once_warns_once_and_expires(): void
    {
        Event::fake([SubscriptionExpiring::class]);
        $subscription = Subscription::factory()->priced()->create(['auto_renew' => false]);

        $this->artisan('subscriptions:renew', ['--sync' => true]);
        $this->artisan('subscriptions:renew', ['--sync' => true]);
        Event::assertDispatchedTimes(SubscriptionExpiring::class, 1);

        $this->travelTo('2027-04-15 10:00');
        $this->artisan('subscriptions:renew', ['--sync' => true]);

        $this->assertSame('expired', $subscription->refresh()->status);
        $this->assertSame(1, $subscription->renewals()->count());
    }

    public function test_suspended_periods_are_not_billed_and_a_cancelled_one_stays_cancelled(): void
    {
        Event::fake([SubscriptionSuspended::class]);
        $subscription = Subscription::factory()->priced()->create();
        $act = fn (string $action) => $this->post(route('subscriptions.transition', $subscription), ['action' => $action]);

        $act('suspend')->assertSessionHasNoErrors();
        Event::assertDispatched(SubscriptionSuspended::class);
        $this->travelTo('2027-06-20 10:00');
        $this->artisan('subscriptions:renew', ['--sync' => true]);
        $this->assertSame(0, $subscription->renewals()->count());

        $act('resume')->assertSessionHasNoErrors();
        $this->assertSame('2027-07-15', $subscription->refresh()->next_billing_date->toDateString());

        $act('cancel')->assertSessionHasNoErrors();
        $act('resume')->assertSessionHasErrors('action');
        $this->assertSame('cancelled', $subscription->refresh()->status);
    }

    public function test_recurring_revenue_is_normalised_to_the_month(): void
    {
        Subscription::factory()->priced('100')->create(['next_billing_date' => today()->addMonths(3)]);
        Subscription::factory()->priced('100')->create(['period' => 'yearly', 'next_billing_date' => today()->addDays(10)]);
        Subscription::factory()->priced('999')->create(['status' => 'suspended']);

        $this->assertSame(
            ['mrr' => '108.33', 'arr' => '1300.00', 'active' => 2, 'expiring' => 1, 'suspended' => 1],
            app(SubscriptionMetrics::class)->summary(),
        );
    }

    public function test_it_needs_permission_and_a_renewed_one_cannot_be_deleted(): void
    {
        $subscription = Subscription::factory()->priced()->create();
        $this->artisan('subscriptions:renew', ['--sync' => true]);
        $this->delete(route('subscriptions.destroy', $subscription))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'user']));
        $this->get(route('subscriptions.index'))->assertForbidden();
        $this->post(route('subscriptions.transition', $subscription), ['action' => 'cancel'])->assertForbidden();
    }
}
