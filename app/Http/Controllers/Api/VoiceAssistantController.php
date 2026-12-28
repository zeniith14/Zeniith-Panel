<?php

namespace App\Http\Controllers\Api;

use App\Actions\FindCustomerByPhone;
use App\Actions\FindCustomerBySpokenName;
use App\Actions\FindOperatorBySpokenName;
use App\Actions\OpenSecretaryTicket;
use App\Actions\OpenVoiceTicket;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConnectionStatusRequest;
use App\Http\Requests\FindVoiceCustomerByPhoneRequest;
use App\Http\Requests\FindVoiceCustomerRequest;
use App\Http\Requests\FindVoiceOperatorRequest;
use App\Http\Requests\StoreSecretaryTicketRequest;
use App\Http\Requests\StoreVoiceTicketRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Services\FreeRadiusService;
use Illuminate\Http\JsonResponse;

/**
 * Endpoint consumati dall'assistente vocale AI (Voice API di GUI-CHIAMATE),
 * protetti dal middleware 'voice.token'. Non espongono dati sensibili dei
 * clienti: solo nome e sedi (l'assistente deve leggerli a voce).
 */
class VoiceAssistantController extends Controller
{
    public function findCustomer(FindVoiceCustomerRequest $request, FindCustomerBySpokenName $find): JsonResponse
    {
        $result = $find($request->string('name')->toString());

        return $this->matchesResponse(
            $result['status'],
            array_map(fn (array $match): Customer => $match['customer'], $result['matches']),
        );
    }

    /** Riconosce l'azienda dal numero di chi chiama (numero della scheda cliente o aggiunto da un plugin). */
    public function findCustomerByPhone(FindVoiceCustomerByPhoneRequest $request, FindCustomerByPhone $find): JsonResponse
    {
        $result = $find($request->string('phone')->toString());

        return $this->matchesResponse($result['status'], $result['customers']);
    }

    /**
     * Stato della connessione di una sede letto da FreeRADIUS (collegata da
     * quanto, oppure scollegata da quando e perché). "unknown" quando non si
     * può dire con certezza: l'assistente in quel caso non ne parla.
     */
    public function connectionStatus(ConnectionStatusRequest $request, FreeRadiusService $radius): JsonResponse
    {
        $site = CustomerSite::query()->findOrFail($request->integer('customer_site_id'));

        return response()->json($radius->getConnectionReport($site));
    }

    /** @param  list<Customer>  $customers */
    private function matchesResponse(string $status, array $customers): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'matches' => array_map(fn (Customer $customer): array => [
                'customer_id' => $customer->id,
                'name' => $customer->name,
                'sites' => $customer->sites
                    ->where('status', '!=', 'released')
                    ->map(fn (CustomerSite $site): array => [
                        'id' => $site->id,
                        'label' => $site->name ?: ($site->fullAddress() ?? "Sede {$site->id}"),
                        'city' => $site->city,
                    ])->values()->all(),
            ], $customers),
        ]);
    }

    /**
     * Cerca un utente del pannello dal nome detto a voce - usato dal segretario
     * per assegnare il ticket senza dover conoscere gli id degli utenti.
     */
    public function findOperator(FindVoiceOperatorRequest $request, FindOperatorBySpokenName $find): JsonResponse
    {
        $operator = $find($request->string('name')->toString());

        return response()->json($operator === null
            ? ['status' => 'none']
            : ['status' => 'found', 'operator' => $operator->only(['id', 'name'])]);
    }

    /** Ticket dettato dal segretario vocale: titolo e descrizione a voce, cliente cercato in anagrafica. */
    public function storeSecretaryTicket(StoreSecretaryTicketRequest $request, OpenSecretaryTicket $openTicket): JsonResponse
    {
        $customer = Customer::query()->findOrFail($request->integer('customer_id'));

        $result = $openTicket(
            $customer,
            $request->string('title')->toString(),
            $request->filled('owner_name') ? $request->string('owner_name')->toString() : null,
            $request->filled('description') ? $request->string('description')->toString() : null,
            $request->filled('intervention_mode') ? $request->string('intervention_mode')->toString() : null,
        );

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['error'] === 'ticket_not_created' ? 502 : 422);
        }

        return response()->json($result, 201);
    }

    public function storeTicket(StoreVoiceTicketRequest $request, OpenVoiceTicket $openTicket): JsonResponse
    {
        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        $site = $request->filled('customer_site_id')
            ? CustomerSite::query()->find($request->integer('customer_site_id'))
            : null;

        $result = $openTicket(
            $customer,
            $site,
            $request->string('summary')->toString(),
            $request->string('transcript')->toString(),
            $request->boolean('general_internet_outage'),
            $request->filled('origin') ? $request->string('origin')->toString() : null,
        );

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['error'] === 'ticket_not_created' ? 502 : 422);
        }

        return response()->json($result, 201);
    }
}
