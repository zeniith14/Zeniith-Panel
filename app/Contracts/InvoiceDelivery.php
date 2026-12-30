<?php

namespace App\Contracts;

/** Recapito delle fatture emesse e stato dell'incasso, registrato dalla fatturazione. */
interface InvoiceDelivery
{
    /**
     * Manda la fattura emessa all'email del cliente.
     *
     * @return string|null L'indirizzo usato; null se non c'è niente da mandare o a chi.
     */
    public function sendToCustomer(int $invoiceId): ?string;

    /**
     * Quali di queste fatture emesse aspettano ancora il pagamento.
     *
     * @param  list<int>  $invoiceIds
     * @return array<int, bool> id fattura => già scaduta
     */
    public function unpaid(array $invoiceIds): array;
}
