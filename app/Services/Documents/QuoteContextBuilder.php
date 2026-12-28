<?php

namespace App\Services\Documents;

use App\Models\DocumentPlaceholder;
use App\Support\Documents\QuoteGenerationRequest;
use Illuminate\Support\Arr;

/**
 * Come PlaceholderContextBuilder, ma per un preventivo: non c'e' ancora un
 * servizio attivo (SiteAssignment). Cliente e sede vengono dedotti come al
 * solito, il resto (offerta, prezzo, campi specifici della sottocategoria
 * come "numero telecamere" o "interni VOIP") arriva a mano dall'operatore -
 * ogni sottocategoria e' semplicemente un DocumentTemplate con il suo set
 * di placeholder manual, non serve una tabella di tipi rigida.
 */
class QuoteContextBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(QuoteGenerationRequest $request): array
    {
        $site = $request->site->loadMissing('customer');
        $customer = $site->customer;

        $context = [
            'customer' => [
                'name' => $customer->name,
                'vat_number' => $customer->vat_number,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ],
            'site' => [
                'name' => $site->name,
                'address' => $site->address,
                'city' => $site->city,
                'province' => $site->province,
                'postal_code' => $site->postal_code,
                'full_address' => $site->fullAddress(),
            ],
        ];

        // Solo i placeholder marcati "manual" possono essere popolati dal
        // form: un utente non può iniettare un valore in customer.* o
        // site.*, che restano sempre dedotti dai dati veri del cliente.
        $manualKeys = DocumentPlaceholder::query()->where('is_manual', true)->where('is_active', true)->pluck('source', 'key');

        foreach ($request->manualValues as $key => $value) {
            $source = $manualKeys->get($key);
            if ($source !== null && trim((string) $value) !== '') {
                Arr::set($context, $source, trim((string) $value));
            }
        }

        return $context;
    }
}
