<?php

namespace App\Contracts;

use App\Models\CatalogItem;
use App\Models\Customer;

/**
 * Il prezzo di una voce per un cliente. Di base è il prezzo di listino della
 * voce; il plugin Vendite lo sostituisce con i suoi listini.
 */
interface PriceResolver
{
    /** @return array{unit_price: string, discount_percent: string} */
    public function resolve(CatalogItem $item, ?Customer $customer): array;
}
