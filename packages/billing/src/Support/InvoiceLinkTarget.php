<?php

namespace Modules\Billing\Support;

use App\Contracts\DocumentLinkTarget;
use Modules\Billing\Models\Invoice;

/** Permette di collegare documenti dell'archivio del core a fatture e note di credito. */
final class InvoiceLinkTarget implements DocumentLinkTarget
{
    public function key(): string
    {
        return 'invoice';
    }

    public function label(): string
    {
        return 'Fattura / Nota di credito';
    }

    public function find(string $code): ?int
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        return Invoice::query()
            ->where('number', $code)
            ->value('id');
    }

    public function describe(int $id): ?array
    {
        $invoice = Invoice::query()->find($id);

        if ($invoice === null) {
            return null;
        }

        $prefix = $invoice->number ?? ($invoice->isCreditNote() ? 'Bozza NC' : 'Bozza FT');

        return [
            'title' => "{$prefix} — {$invoice->description}",
            'url' => route('billing.invoices.show', $invoice),
            'customer_id' => $invoice->customer_id,
        ];
    }
}
