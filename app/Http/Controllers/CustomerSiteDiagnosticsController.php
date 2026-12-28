<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCustomerSiteDiagnosticsRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Http\RedirectResponse;

/**
 * Configura i parametri di diagnostica di rete (Zabbix/RADIUS) di UNA
 * singola sede - non del cliente: un cliente con più sedi ha PC diversi
 * in luoghi diversi, ognuno col proprio gruppo host Zabbix (vedi
 * CustomerSite::hasNetworkDiagnostics()). Stesso valore usato sia dalla
 * pagina "Diagnostica Rete" nel gestionale sia dal bot Audit Centralizzato.
 */
class CustomerSiteDiagnosticsController extends Controller
{
    public function update(
        UpdateCustomerSiteDiagnosticsRequest $request,
        Customer $customer,
        CustomerSite $site,
    ): RedirectResponse {
        // La sede deve appartenere davvero al cliente della URL - evita che
        // qualcuno modifichi la sede di un altro cliente passando un id a caso.
        abort_unless($site->customer_id === $customer->id, 404);

        $data = $request->validated();

        // Campo password-like: se lasciato vuoto in modifica, non tocca il
        // valore già salvato (evita di "cancellare" un token già cifrato
        // solo perché l'utente non lo ha ridigitato).
        if (blank($data['zabbix_auth_token'] ?? null)) {
            unset($data['zabbix_auth_token']);
        }

        $site->update($data);

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', "Diagnostica di rete di «{$site->name}» aggiornata.");
    }
}
