<?php

namespace Tests\Feature;

use App\Jobs\SyncCustomerToZammadJob;
use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CustomerSiteZammadSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_site_resyncs_the_customer_to_zammad(): void
    {
        $customer = Customer::factory()->create();
        Queue::fake();

        CustomerSite::factory()->for($customer)->create(['address' => 'Via Roma 1']);

        Queue::assertPushed(SyncCustomerToZammadJob::class, 1);
    }

    public function test_a_moved_site_resyncs_the_customer_to_zammad(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create(['address' => 'Via Roma 1']);
        Queue::fake();

        $site->update(['address' => 'Via Milano 2']);

        Queue::assertPushed(SyncCustomerToZammadJob::class, 1);
    }

    public function test_a_change_unrelated_to_the_address_does_not_resync(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create();
        Queue::fake();

        $site->update(['name' => 'Nuovo nome interno']);

        Queue::assertNotPushed(SyncCustomerToZammadJob::class);
    }
}
