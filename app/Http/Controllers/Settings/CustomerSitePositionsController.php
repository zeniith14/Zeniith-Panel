<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateCustomerSitePositionRequest;
use App\Models\CustomerSite;
use App\Services\CustomerSiteGeocoder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerSitePositionsController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();

        $sites = CustomerSite::query()
            ->select([
                'id',
                'customer_id',
                'name',
                'address',
                'city',
                'province',
                'postal_code',
                'country',
                'lat',
                'lng',
                'position_source',
                'geocoded_address',
                'geocoded_at',
            ])
            ->with('customer:id,name')
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(function ($query) use ($like): void {
                    $query
                        ->where('name', 'like', $like)
                        ->orWhere('address', 'like', $like)
                        ->orWhere('city', 'like', $like)
                        ->orWhere('province', 'like', $like)
                        ->orWhere('postal_code', 'like', $like)
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $like));
                });
            })
            ->when($status === 'mapped', fn ($query) => $query->whereNotNull('lat')->whereNotNull('lng'))
            ->when($status === 'unmapped', function ($query): void {
                $query->where(fn ($query) => $query->whereNull('lat')->orWhereNull('lng'));
            })
            ->orderBy('customer_id')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(30)
            ->withQueryString();

        return view('settings.customer-site-positions.index', [
            'sites' => $sites,
            'filters' => [
                'q' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function update(
        UpdateCustomerSitePositionRequest $request,
        CustomerSite $site,
    ): RedirectResponse {
        $coordinates = $request->validated();

        $site->update([
            'lat' => $coordinates['lat'] ?? null,
            'lng' => $coordinates['lng'] ?? null,
            'position_source' => isset($coordinates['lat'], $coordinates['lng']) ? 'manual' : null,
            'geocoded_address' => null,
            'geocoded_at' => null,
        ]);

        return back()->with('success', 'Coordinate della sede aggiornate.');
    }

    public function geocode(
        CustomerSite $site,
        CustomerSiteGeocoder $geocoder,
    ): RedirectResponse {
        if ($site->hasManualCoordinates()) {
            return back()->with('success', 'Le coordinate manuali sono state mantenute.');
        }

        if (! $geocoder->geocodeAndSave($site, true)) {
            return back()->withErrors([
                'geocode' => 'Posizione non trovata. Verifica indirizzo, CAP, città e provincia oppure inserisci le coordinate manualmente.',
            ]);
        }

        return back()->with('success', 'Sede geolocalizzata correttamente dal suo indirizzo.');
    }
}
