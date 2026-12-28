<?php

namespace App\Contracts;

/**
 * Ciò che il core mostra della rete (contatori del menu e livelli della mappa).
 * Lo fornisce il plugin che gestisce la rete: senza, il core non ne sa nulla.
 */
interface NetworkOverview
{
    /** @return array<string, int> */
    public function counts(): array;

    /** @return list<array<string, mixed>> */
    public function popPoints(): array;

    /** @return list<array<string, mixed>> */
    public function brasPoints(): array;
}
