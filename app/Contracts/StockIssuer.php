<?php

namespace App\Contracts;

use App\Models\User;
use InvalidArgumentException;

/**
 * Chi sa scaricare la merce consegnata. Il core non ne ha uno: lo registra il
 * plugin di magazzino, e chi lo usa controlla con bound().
 */
interface StockIssuer
{
    /** @return array<int, string> Magazzini attivi: id => nome. */
    public function warehouses(): array;

    /**
     * Scarica un articolo. Non fa nulla se la voce non è un prodotto.
     *
     * @throws InvalidArgumentException se la giacenza non basta o servono i seriali.
     */
    public function issue(int $warehouseId, int $catalogItemId, string $quantity, string $reference, User $user): void;

    /** Costo medio di un articolo, per valorizzare ciò che se ne ricava; "0" se non noto. */
    public function unitCost(int $catalogItemId): string;
}
