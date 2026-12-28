<?php

namespace Tests\Feature\Services;

use App\Models\CustomerSite;
use App\Services\CustomerSiteGeocoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerSiteGeocoderTest extends TestCase
{
    use RefreshDatabase;

    public function test_geocoder_uses_the_postal_code_and_saves_coordinates(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '40.8517991', 'lon' => '14.2681202'],
            ]),
        ]);

        $site = CustomerSite::factory()->create([
            'address' => 'Via Toledo 1',
            'postal_code' => '80134',
            'city' => 'Napoli',
            'province' => 'NA',
            'country' => 'Italia',
            'lat' => null,
            'lng' => null,
        ]);

        $result = app(CustomerSiteGeocoder::class)->geocodeAndSave($site);

        $this->assertTrue($result);
        $site->refresh();
        $this->assertSame('40.8517991', $site->lat);
        $this->assertSame('14.2681202', $site->lng);
        $this->assertSame('automatic', $site->position_source);
        $this->assertStringContainsString('80134', $site->geocoded_address);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'nominatim.openstreetmap.org/search')
            && str_contains((string) $request['q'], '80134'));
    }

    public function test_geocoder_does_not_replace_existing_coordinates_without_force(): void
    {
        Http::preventStrayRequests();
        $site = CustomerSite::factory()->create([
            'lat' => 40.0,
            'lng' => 14.0,
            'position_source' => 'manual',
        ]);

        $result = app(CustomerSiteGeocoder::class)->geocodeAndSave($site);

        $this->assertFalse($result);
        Http::assertNothingSent();
    }
}
