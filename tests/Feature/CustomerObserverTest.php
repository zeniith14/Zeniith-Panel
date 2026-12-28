<?php

namespace Tests\Feature;

use App\Jobs\SyncCustomerToZammadJob;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_customer_dispatches_the_zammad_sync_job(): void
    {
        Queue::fake();

        $customer = Customer::factory()->create();

        Queue::assertPushed(SyncCustomerToZammadJob::class, fn ($job) => $job->customerId === $customer->id);
    }

    public function test_creating_a_customer_creates_its_folder(): void
    {
        Storage::fake('local');

        $customer = Customer::factory()->create();

        Storage::disk('local')->assertExists("customers/{$customer->id}");
    }

    public function test_changing_the_name_dispatches_the_sync_job_again(): void
    {
        $customer = Customer::factory()->create();
        Queue::fake();

        $customer->update(['name' => 'Nuovo nome S.r.l.']);

        Queue::assertPushed(SyncCustomerToZammadJob::class, fn ($job) => $job->customerId === $customer->id);
    }

    public function test_changing_an_unrelated_field_does_not_dispatch_the_job(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        Queue::fake();

        $customer->update(['status' => 'suspended']);

        Queue::assertNotPushed(SyncCustomerToZammadJob::class);
    }
}
