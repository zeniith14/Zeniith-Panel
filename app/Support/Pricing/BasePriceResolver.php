<?php

namespace App\Support\Pricing;

use App\Contracts\PriceResolver;
use App\Models\CatalogItem;
use App\Models\Customer;

final class BasePriceResolver implements PriceResolver
{
    public function resolve(CatalogItem $item, ?Customer $customer): array
    {
        return ['unit_price' => (string) $item->base_price, 'discount_percent' => '0'];
    }
}
