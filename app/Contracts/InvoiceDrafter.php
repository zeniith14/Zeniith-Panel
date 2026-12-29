<?php

namespace App\Contracts;

use App\Models\Customer;
use App\Support\Sales\DocumentTotals;
use Carbon\CarbonInterface;

/**
 * Chi sa trasformare delle righe in una fattura. Il core non ne ha una: la
 * registra il plugin di fatturazione, e chi la usa controlla con bound().
 */
interface InvoiceDrafter
{
    /**
     * @param  bool  $issue  Emettere subito, assegnando il numero; altrimenti resta una bozza.
     * @return int Identificativo interno della fattura creata.
     */
    public function draft(Customer $customer, string $description, DocumentTotals $totals, ?CarbonInterface $dueDate, bool $issue = false): int;

    /** Come chiamare una fattura nelle pagine di altri moduli; null se non esiste più. */
    public function label(int $invoiceId): ?string;
}
