<?php

namespace Modules\Sales\Support;

use App\Models\Customer;
use App\Support\CustomerExtensions\CustomerExtension;
use Illuminate\Validation\Rule;
use Modules\Sales\Models\CustomerSalesSetting;

/** Gruppo e listino nel modulo del cliente. */
final class SalesCustomerExtension extends CustomerExtension
{
    public function formView(): ?string
    {
        return 'sales::customers.fields';
    }

    public function rules(?Customer $customer): array
    {
        return [
            'customer_group_id' => ['nullable', Rule::exists('customer_groups', 'id')],
            'price_list_id' => ['nullable', Rule::exists('price_lists', 'id')],
        ];
    }

    public function save(Customer $customer, array $data): void
    {
        if (array_key_exists('customer_group_id', $data) || array_key_exists('price_list_id', $data)) {
            CustomerSalesSetting::query()->updateOrCreate(['customer_id' => $customer->id], $data);
        }
    }
}
