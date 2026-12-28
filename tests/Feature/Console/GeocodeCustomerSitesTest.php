<?php

namespace Tests\Feature\Console;

use App\Models\CustomerSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GeocodeCustomerSitesTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_geocodes_sites_without_coordinates(): void
    {
        // Questo test riguarda il comando artisan (la "rete di sicurezza"),
        // non la geolocalizzazione automatica in tempo reale che parte da
        // sola alla creazione della sede (vedi CustomerSiteObserverTest) -
        // la disattiviamo qui per isolare cosa si sta davvero testando.
        Queue::fake();

        Http::preventStrayRequests();
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '40.851799', 'lon' => '14.268120'],
            ]),
        ]);

        $site = CustomerSite::factory()->create([
            'address' => 'Via Toledo 1',
            'city' => 'Napoli',
            'lat' => null,
            'lng' => null,
        ]);

        $this->artisan('customers:geocode-sites', ['--limit' => 1, '--delay' => 0])
            ->expectsOutputToContain('Sedi geolocalizzate: 1. Non trovate: 0.')
            ->assertSuccessful();

        $this->assertDatabaseHas('customer_sites', [
            'id' => $site->id,
            'position_source' => 'automatic',
            'lat' => 40.851799,
            'lng' => 14.268120,
        ]);
    }

    public function test_command_rejects_invalid_limits(): void
    {
        $this->artisan('customers:geocode-sites', ['--limit' => 0, '--delay' => 0])
            ->expectsOutputToContain('Le opzioni --limit e --delay non sono valide.')
            ->assertExitCode(2);

        Http::assertNothingSent();
    }
}
