<?php

namespace App\Services;

use App\Models\CustomerSite;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class CustomerSiteGeocoder
{
    public function fullAddress(CustomerSite $site): ?string
    {
        $address = collect([
            $site->address,
            $site->postal_code,
            $site->city,
            $site->province,
            $site->country ?: 'Italia',
        ])
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->implode(', ');

        return $this->isAddressSufficient($address) ? $address : null;
    }

    public function isAddressSufficient(?string $address): bool
    {
        $address = trim((string) $address);

        if ($address === '') {
            return false;
        }

        return Str::length($address) >= 3
            && preg_match('/[a-zA-Z]/', $address);
    }

    public function geocodeSite(CustomerSite $site): ?array
    {
        $address = $this->fullAddress($site);

        if (! $address) {
            return null;
        }

        return $this->geocodeAddress($address);
    }

    public function geocodeAddress(string $address): ?array
    {
        if (! $this->isAddressSufficient($address)) {
            return null;
        }

        foreach ([
            fn () => $this->geocodeWithNominatim($address),
            fn () => $this->geocodeWithArcgis($address),
        ] as $provider) {
            $result = $provider();

            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    private function geocodeWithNominatim(string $address): ?array
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders([
                    'User-Agent' => config('app.url', 'https://localhost').' customer-site-geocoder',
                ])
                ->connectTimeout(2)
                ->timeout(5)
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $address,
                    'format' => 'jsonv2',
                    'limit' => 1,
                    'addressdetails' => 0,
                    'countrycodes' => str_contains(Str::lower($address), 'ital') ? 'it' : null,
                ]);

            if (! $response->ok()) {
                return null;
            }

            $first = collect($response->json())->first();

            if (! is_array($first) || ! isset($first['lat'], $first['lon'])) {
                return null;
            }

            return $this->normalizeResult((float) $first['lat'], (float) $first['lon'], $address);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function geocodeWithArcgis(string $address): ?array
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(2)
                ->timeout(6)
                ->get('https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/findAddressCandidates', [
                    'SingleLine' => $address,
                    'f' => 'json',
                    'maxLocations' => 1,
                    'outFields' => 'Match_addr',
                    'countryCode' => str_contains(Str::lower($address), 'ital') ? 'ITA' : null,
                ]);

            if (! $response->ok()) {
                return null;
            }

            $candidate = collect($response->json('candidates', []))->first();
            $location = is_array($candidate) ? ($candidate['location'] ?? null) : null;

            if (! is_array($location) || ! isset($location['y'], $location['x'])) {
                return null;
            }

            return $this->normalizeResult((float) $location['y'], (float) $location['x'], $address);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function normalizeResult(float $lat, float $lng, string $address): ?array
    {
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return null;
        }

        return [
            'lat' => round($lat, 7),
            'lng' => round($lng, 7),
            'address' => $address,
        ];
    }

    public function geocodeAndSave(CustomerSite $site, bool $force = false): bool
    {
        if (! $force && $site->lat !== null && $site->lng !== null) {
            return false;
        }

        if (! $force && $site->position_source === 'manual') {
            return false;
        }

        $result = $this->geocodeSite($site);

        if (! $result) {
            return false;
        }

        $site->lat = $result['lat'];
        $site->lng = $result['lng'];
        $site->position_source = 'automatic';
        $site->geocoded_address = $result['address'];
        $site->geocoded_at = now();
        $site->save();

        return true;
    }
}
