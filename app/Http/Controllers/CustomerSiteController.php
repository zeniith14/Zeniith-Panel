<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerSiteRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Sedi aggiunte a mano. Quelle che un plugin attivo importa da un altro
 * programma non si modificano né si cancellano da qui: il prossimo import le
 * sovrascriverebbe.
 */
class CustomerSiteController extends Controller
{
    public function store(StoreCustomerSiteRequest $request, Customer $customer): RedirectResponse
    {
        $customer->sites()->create([
            ...$request->validated(),
            'site_type' => 'operational',
            'status' => $request->validated('status') ?? 'pending',
            'parent_id' => $customer->sites()->where('site_type', 'legal')->value('id'),
            'country' => $request->validated('country') ?: 'Italia',
        ]);

        return to_route('clients.show', $customer)->with('status', 'Sede aggiunta.');
    }

    public function update(StoreCustomerSiteRequest $request, Customer $customer, CustomerSite $site): RedirectResponse
    {
        $this->assertManual($site);
        $site->update($request->validated());

        return to_route('clients.show', $customer)->with('status', 'Sede aggiornata.');
    }

    public function destroy(Customer $customer, CustomerSite $site): RedirectResponse
    {
        $this->assertManual($site);

        $hasIpAssignments = $site->isRelation('ipAssignments') && $site->ipAssignments()->exists();

        $inUse = $site->assignments()->exists() || $site->workOrders()->exists()
            || $hasIpAssignments || $site->assetAssignments()->exists();
        if ($inUse) {
            throw ValidationException::withMessages(['site' => 'La sede ha servizi, ordini di lavoro, IP o asset collegati: non può essere eliminata.']);
        }

        $site->delete();

        return to_route('clients.show', $customer)->with('status', 'Sede eliminata.');
    }

    private function assertManual(CustomerSite $site): void
    {
        $manager = app(CustomerExtensionRegistry::class)->siteManager($site);

        if ($manager !== null) {
            throw ValidationException::withMessages(['site' => "Le sedi importate da {$manager} si gestiscono in {$manager}: non si modificano né si eliminano da qui."]);
        }
    }
}
