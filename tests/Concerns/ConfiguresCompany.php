<?php

namespace Tests\Concerns;

use Modules\Billing\Models\BillingSetting;

trait ConfiguresCompany
{
    /** I dati fiscali senza cui non si emette: tutti inventati. */
    protected function configureCompany(): void
    {
        BillingSetting::query()->create([
            'company_name' => 'Azienda di Prova S.r.l.', 'vat_number' => '99900000000',
            'address' => 'Via di Prova 1', 'postal_code' => '00000', 'city' => 'Borgo Esempio',
        ]);
    }
}
