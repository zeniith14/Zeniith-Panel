<?php

namespace Tests\Feature;

use App\Jobs\GeocodeCustomerSiteJob;
use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CustomerSiteObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_site_with_an_address_dispatches_the_geocoding_job(): void
    {
        Queue::fake();

        $site = CustomerSite::factory()->for(Customer::factory()->create())->create([
            'address' => 'Piazza del Plebiscito',
            'city' => 'Napoli',
            'lat' => null,
            'lng' => null,
        ]);

        Queue::assertPushed(GeocodeCustomerSiteJob::class, fn ($job) => $job->customerSiteId === $site->id && ! $job->force);
    }

    public function test_creating_a_site_that_already_has_coordinates_does_not_dispatch_the_job(): void
    {
        Queue::fake();

        CustomerSite::factory()->for(Customer::factory()->create())->create([
            'lat' => 40.85,
            'lng' => 14.26,
        ]);

        Queue::assertNotPushed(GeocodeCustomerSiteJob::class);
    }

    public function test_changing_the_address_of_an_existing_site_dispatches_the_job_forced(): void
    {
        $site = CustomerSite::factory()->for(Customer::factory()->create())->create([
            'address' => 'Via Vecchia 1',
            'lat' => 40.85,
            'lng' => 14.26,
            'position_source' => 'automatic',
        ]);

        Queue::fake();

        $site->update(['address' => 'Via Nuova 99']);

        Queue::assertPushed(GeocodeCustomerSiteJob::class, fn ($job) => $job->customerSiteId === $site->id && $job->force);
    }

    public function test_changing_an_unrelated_field_does_not_dispatch_the_job(): void
    {
        $site = CustomerSite::factory()->for(Customer::factory()->create())->create([
            'lat' => 40.85,
            'lng' => 14.26,
            'position_source' => 'automatic',
        ]);

        Queue::fake();

        $site->update(['name' => 'Nuovo nome sede']);

        Queue::assertNotPushed(GeocodeCustomerSiteJob::class);
    }

    public function test_a_manually_positioned_site_is_never_touched_even_if_the_address_changes(): void
    {
        $site = CustomerSite::factory()->for(Customer::factory()->create())->create([
            'lat' => 40.85,
            'lng' => 14.26,
            'position_source' => 'manual',
        ]);

        Queue::fake();

        $site->update(['address' => 'Un indirizzo diverso']);

        Queue::assertNotPushed(GeocodeCustomerSiteJob::class);
    }
}
