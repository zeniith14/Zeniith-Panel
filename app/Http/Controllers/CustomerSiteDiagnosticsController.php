<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCustomerSiteDiagnosticsRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

/**
 * Parametri di diagnostica RADIUS di una singola sede (vedi
 * CustomerSite::hasNetworkDiagnostics()).
 */
class CustomerSiteDiagnosticsController extends Controller
{
    public function update(
        UpdateCustomerSiteDiagnosticsRequest $request,
        Customer $customer,
        CustomerSite $site,
    ): RedirectResponse {
        abort_unless(Route::has('network-status.index'), 404);

        // La sede deve appartenere davvero al cliente della URL - evita che
        // qualcuno modifichi la sede di un altro cliente passando un id a caso.
        abort_unless($site->customer_id === $customer->id, 404);

        $data = $request->validated();

        $site->update($data);

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', "Diagnostica di rete di «{$site->name}» aggiornata.");
    }
}
