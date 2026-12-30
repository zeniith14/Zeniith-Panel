<?php

namespace Modules\Billing\Support;

use App\Contracts\CompanyProfile;
use Modules\Billing\Models\BillingSetting;

/** L'intestazione presa dalle impostazioni di fatturazione. */
final class BillingCompanyProfile implements CompanyProfile
{
    public function name(): string
    {
        return BillingSetting::current()->company_name ?: (string) config('app.name');
    }

    public function lines(): array
    {
        $settings = BillingSetting::current();

        return array_values(array_filter([
            $settings->fullAddress(),
            $settings->vat_number ? "P. IVA {$settings->vat_number}" : null,
            collect([$settings->phone, $settings->email])->filter()->implode(' · '),
        ]));
    }
}
