<?php

namespace App\Support\Sales;

use App\Models\Customer;

/** Copia dei dati fiscali del cliente, da conservare insieme al documento. */
final class CustomerSnapshot
{
    /** @return array<string, string|null> */
    public static function of(Customer $customer): array
    {
        $site = $customer->legalSite() ?? $customer->operationalSite();

        return [
            'name' => $customer->name,
            'vat_number' => $customer->vat_number,
            'fiscal_code' => $customer->fiscal_code,
            'pec' => $customer->pec,
            'sdi_code' => $customer->sdi_code,
            'email' => $customer->email,
            'address' => $site?->fullAddress(),
        ];
    }
}
