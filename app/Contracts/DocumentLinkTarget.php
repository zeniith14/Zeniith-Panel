<?php

namespace App\Contracts;

/**
 * Qualcosa a cui si può collegare un documento. Il core ne ha alcuni; ogni
 * plugin registra i propri in DocumentLinkRegistry.
 */
interface DocumentLinkTarget
{
    /** Nome breve salvato nel database, es. "ticket". */
    public function key(): string;

    public function label(): string;

    /** L'identificativo del record con quel codice; null se non c'è. */
    public function find(string $code): ?int;

    /** @return array{title: string, url: string|null, customer_id: int|null}|null Null se non esiste più. */
    public function describe(int $id): ?array;
}
