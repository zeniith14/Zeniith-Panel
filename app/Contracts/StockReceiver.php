<?php

namespace App\Contracts;

use App\Models\User;
use InvalidArgumentException;

/**
 * Chi sa caricare la merce arrivata. Il core non ne ha uno: lo registra il
 * plugin di magazzino, e chi lo usa controlla con bound().
 */
interface StockReceiver
{
    /** @return array<int, string> Magazzini attivi: id => nome. */
    public function warehouses(): array;

    /**
     * Carica un articolo. Non fa nulla se la voce non è un prodotto.
     *
     * @throws InvalidArgumentException se il carico non è possibile (es. servono i seriali).
     */
    public function receive(int $warehouseId, int $catalogItemId, string $quantity, string $unitCost, string $reference, User $user): void;

    /** @return array<int, string> Articoli sotto la scorta minima: id voce => quantità mancante. */
    public function shortages(): array;
}
