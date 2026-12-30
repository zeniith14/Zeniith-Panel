<?php

namespace App\Contracts;

/** Le scorte con una regola di riordino, per chi deve comprare. */
interface StockShortages
{
    /**
     * Giacenza e soglie sommate su tutti i magazzini, solo per le voci con una minima.
     *
     * @return list<array{catalog_item_id: int, on_hand: string, min: string, max: string}>
     */
    public function reorderRules(): array;
}
