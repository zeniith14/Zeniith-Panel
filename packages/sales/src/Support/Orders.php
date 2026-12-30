<?php

namespace Modules\Sales\Support;

use App\Contracts\InvoiceDrafter;
use App\Contracts\StockIssuer;
use App\Models\Document;
use App\Models\DocumentLine;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Support\Sales\DocumentTotals;
use App\Support\Sales\LineCalculator;
use App\Support\Sequences\SequenceGenerator;
use App\Support\Visibility\RecordVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Sales\Models\Delivery;
use Modules\Sales\Models\DeliveryLine;
use Modules\Sales\Models\OrderInvoice;
use Modules\Sales\Models\OrderInvoiceLine;
use RoundingMode;

/**
 * Gli ordini dei clienti (documenti di tipo "purchase_order" con delle righe):
 * chi li vede, quanto è stato consegnato e fatturato, consegne e fatture.
 */
final class Orders
{
    public function __construct(
        private readonly RecordVisibility $visibility,
        private readonly LineCalculator $calculator,
        private readonly SequenceGenerator $sequences,
    ) {}

    /**
     * Gli ordini che l'utente può vedere. Il responsabile è chi ha generato
     * la prima versione dell'ordine.
     *
     * @return Builder<Document>
     */
    public function visibleTo(User $user): Builder
    {
        $query = Document::query()->where('type', 'purchase_order')
            ->whereHas('latestVersion', fn (Builder $version) => $version->whereHas('lines'));
        $ids = $this->visibility->userIds($user, 'sales_orders');

        return $ids === null ? $query : $query->whereHas('versions', fn (Builder $version) => $version->where('version_number', 1)->whereIn('generated_by_id', $ids));
    }

    /**
     * Filtra per stato direttamente nel database.
     *
     * @param  Builder<Document>  $query
     */
    public function whereStatus(Builder $query, string $status): void
    {
        $ordered = 'coalesce((select sum(l.quantity) from document_lines l where l.lineable_type = ? and l.lineable_id = '
            .'(select v.id from document_versions v where v.document_id = documents.id order by v.version_number desc limit 1)), 0)';
        $delivered = 'coalesce((select sum(dl.quantity) from sales_delivery_lines dl inner join sales_deliveries d on d.id = dl.sales_delivery_id where d.document_id = documents.id), 0)';
        $invoiced = 'coalesce((select sum(il.quantity) from sales_order_invoice_lines il inner join sales_order_invoices i on i.id = il.sales_order_invoice_id where i.document_id = documents.id), 0)';
        $type = [(new DocumentVersion)->getMorphClass()];

        match ($status) {
            'to_deliver' => $query->whereRaw("{$delivered} < {$ordered}", $type),
            'to_invoice' => $query->whereRaw("{$invoiced} < {$ordered}", $type),
            'done' => $query->whereRaw("{$delivered} >= {$ordered}", $type)->whereRaw("{$invoiced} >= {$ordered}", $type),
            default => null,
        };
    }

    /**
     * Per ogni riga dell'ordine: quanto ordinato, consegnato e fatturato.
     *
     * @return Collection<int, array{line: DocumentLine, ordered: string, delivered: string, invoiced: string}>
     */
    public function progress(Document $order): Collection
    {
        $delivered = DeliveryLine::query()->whereIn('sales_delivery_id', Delivery::query()->where('document_id', $order->id)->select('id'))
            ->get()->groupBy('document_line_id');
        $invoiced = OrderInvoiceLine::query()->whereIn('sales_order_invoice_id', OrderInvoice::query()->where('document_id', $order->id)->select('id'))
            ->get()->groupBy('document_line_id');
        $sum = fn (?Collection $rows): string => ($rows ?? collect())->reduce(fn (string $total, $row): string => bcadd($total, (string) $row->quantity, 4), '0');

        return $order->latestVersion()->firstOrFail()->lines()->get()->toBase()->map(fn (DocumentLine $line): array => [
            'line' => $line,
            'ordered' => bcadd((string) $line->quantity, '0', 4),
            'delivered' => bcadd($sum($delivered->get($line->id)), '0', 4),
            'invoiced' => bcadd($sum($invoiced->get($line->id)), '0', 4),
        ]);
    }

    /**
     * Registra una consegna e, se scelto un magazzino, scarica i prodotti.
     * Tutto o niente: se la giacenza non basta non resta nulla.
     *
     * @param  array<int, string|float|null>  $quantities  id riga => quantità
     */
    public function deliver(Document $order, array $quantities, string $date, ?int $warehouseId, ?string $notes, User $user): Delivery
    {
        return DB::transaction(function () use ($order, $quantities, $date, $warehouseId, $notes, $user): Delivery {
            Document::query()->lockForUpdate()->findOrFail($order->id);

            $chosen = [];
            foreach ($this->progress($order) as $row) {
                $quantity = bcadd((string) ($quantities[$row['line']->id] ?? '0'), '0', 4);
                if (bccomp($quantity, '0', 4) === 0) {
                    continue;
                }
                if (bccomp($quantity, '0', 4) < 0 || bccomp(bcadd($row['delivered'], $quantity, 4), $row['ordered'], 4) > 0) {
                    throw new InvalidArgumentException("«{$row['line']->description}»: la quantità supera quella ancora da consegnare.");
                }
                $chosen[] = [$row['line'], $quantity];
            }

            if ($chosen === []) {
                throw new InvalidArgumentException('Indica almeno una quantità da consegnare.');
            }

            $delivery = Delivery::query()->create([
                'number' => $this->sequences->next('delivery'),
                'document_id' => $order->id,
                'delivered_on' => $date,
                'notes' => $notes,
                'created_by_id' => $user->id,
            ]);

            foreach ($chosen as [$line, $quantity]) {
                $delivery->lines()->create(['document_line_id' => $line->id, 'quantity' => $quantity]);

                if ($warehouseId !== null && $line->catalog_item_id !== null && app()->bound(StockIssuer::class)) {
                    app(StockIssuer::class)->issue($warehouseId, $line->catalog_item_id, $quantity, $delivery->number, $user);
                }
            }

            return $delivery;
        }, 3);
    }

    /**
     * Prepara una bozza di fattura per ciò che non è ancora fatturato:
     * tutto l'ordinato oppure solo il già consegnato.
     *
     * @param  'ordered'|'delivered'  $basis
     * @return int Identificativo della fattura.
     */
    public function invoice(Document $order, string $basis): int
    {
        if (! app()->bound(InvoiceDrafter::class)) {
            throw new InvalidArgumentException('Accendi il plugin di fatturazione per creare le fatture.');
        }

        return DB::transaction(function () use ($order, $basis): int {
            Document::query()->lockForUpdate()->findOrFail($order->id);
            $this->forgetDeletedInvoices($order->id);

            $rows = $this->progress($order)
                ->map(fn (array $row): array => ['line' => $row['line'], 'quantity' => bcsub($row[$basis], $row['invoiced'], 4)])
                ->filter(fn (array $row): bool => bccomp($row['quantity'], '0', 4) > 0)
                ->values();

            if ($rows->isEmpty()) {
                throw new InvalidArgumentException($basis === 'delivered' ? 'Non c’è niente di consegnato ancora da fatturare.' : 'L’ordine è già tutto fatturato.');
            }

            $totals = $this->calculator->calculate($rows->map(fn (array $row): array => [
                ...$row['line']->only($row['line']->getFillable()),
                'quantity' => $row['quantity'],
            ])->all());

            $deducted = $this->depositToDeduct($order->id, $totals);
            if ($deducted !== []) {
                $totals = $this->calculator->calculate([
                    ...$totals->lines,
                    ...array_map(fn (array $part): array => $this->depositLine($part, "Storno acconto ordine {$order->number}", '-'.$part['net']), $deducted),
                ]);
            }

            $invoiceId = app(InvoiceDrafter::class)->draft($order->customer, "Ordine {$order->number}", $totals, null);
            $link = OrderInvoice::query()->create(['document_id' => $order->id, 'invoice_id' => $invoiceId, 'deducted' => $deducted ?: null]);
            foreach ($rows as $row) {
                $link->lines()->create(['document_line_id' => $row['line']->id, 'quantity' => $row['quantity']]);
            }

            return $invoiceId;
        }, 3);
    }

    /**
     * Fattura di acconto: una percentuale dell'ordine, divisa per aliquota.
     * Le fatture successive la stornano in proporzione a ciò che fatturano.
     *
     * @return int Identificativo della fattura.
     */
    public function invoiceDeposit(Document $order, string $percent): int
    {
        if (! app()->bound(InvoiceDrafter::class)) {
            throw new InvalidArgumentException('Accendi il plugin di fatturazione per creare le fatture.');
        }

        return DB::transaction(function () use ($order, $percent): int {
            Document::query()->lockForUpdate()->findOrFail($order->id);
            $this->forgetDeletedInvoices($order->id);

            $links = OrderInvoice::query()->where('document_id', $order->id)->get();
            if ($links->contains(fn (OrderInvoice $link): bool => $link->deposit === null)) {
                throw new InvalidArgumentException('L’acconto si chiede prima di fatturare le righe dell’ordine.');
            }
            $already = $links->reduce(fn (string $sum, OrderInvoice $link): string => bcadd($sum, (string) $link->deposit_percent, 2), '0');
            if (bccomp(bcadd($already, $percent, 2), '100', 2) > 0) {
                throw new InvalidArgumentException("Gli acconti già chiesti arrivano al {$already}%: non si può superare il 100%.");
            }

            $lines = $order->latestVersion()->firstOrFail()->lines()->get()->map(fn (DocumentLine $line): array => $line->only($line->getFillable()))->all();
            $parts = [];
            foreach ($this->calculator->calculate($lines)->summaries as $summary) {
                $net = bcadd(bcround(bcdiv(bcmul((string) $summary['taxable_total'], $percent, 6), '100', 8), 2, RoundingMode::HalfAwayFromZero), '0', 2);
                if (bccomp($net, '0', 2) > 0) {
                    $parts[] = ['tax_rate' => $summary['tax_rate'], 'tax_natura' => $summary['tax_natura'], 'tax_esigibilita' => $summary['tax_esigibilita'], 'net' => $net];
                }
            }

            if ($parts === []) {
                throw new InvalidArgumentException('L’ordine non ha importi su cui chiedere un acconto.');
            }

            $label = 'Acconto '.rtrim(rtrim(number_format((float) $percent, 2, ',', ''), '0'), ',')."% ordine {$order->number}";
            $totals = $this->calculator->calculate(array_map(fn (array $part): array => $this->depositLine($part, $label, $part['net']), $parts));
            $invoiceId = app(InvoiceDrafter::class)->draft($order->customer, $label, $totals, null);
            OrderInvoice::query()->create(['document_id' => $order->id, 'invoice_id' => $invoiceId, 'deposit' => $parts, 'deposit_percent' => $percent]);

            return $invoiceId;
        }, 3);
    }

    /** @return list<array<string, mixed>> Per ogni aliquota, quanto acconto togliere da questa fattura. */
    private function depositToDeduct(int $orderId, DocumentTotals $totals): array
    {
        $links = OrderInvoice::query()->where('document_id', $orderId)->get();
        $key = fn (array $part): string => bcadd((string) $part['tax_rate'], '0', 2).'|'.($part['tax_natura'] ?? '').'|'.$part['tax_esigibilita'];

        $left = [];
        foreach ($links as $link) {
            foreach ($link->deposit ?? [] as $part) {
                $left[$key($part)] = bcadd($left[$key($part)] ?? '0', (string) $part['net'], 2);
            }
        }
        foreach ($links as $link) {
            foreach ($link->deducted ?? [] as $part) {
                $left[$key($part)] = bcsub($left[$key($part)] ?? '0', (string) $part['net'], 2);
            }
        }

        $deducted = [];
        foreach ($totals->summaries as $summary) {
            $available = $left[$key($summary)] ?? '0';
            $net = bccomp($available, (string) $summary['taxable_total'], 2) < 0 ? $available : (string) $summary['taxable_total'];
            if (bccomp($net, '0', 2) > 0) {
                $deducted[] = ['tax_rate' => $summary['tax_rate'], 'tax_natura' => $summary['tax_natura'], 'tax_esigibilita' => $summary['tax_esigibilita'], 'net' => $net];
            }
        }

        return $deducted;
    }

    /**
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private function depositLine(array $part, string $description, string $amount): array
    {
        return [
            'catalog_item_id' => null, 'sku' => null, 'description' => $description, 'unit' => null,
            'quantity' => '1', 'unit_price' => $amount, 'discount_percent' => '0', 'tax_rate_id' => null,
            'tax_rate' => $part['tax_rate'], 'tax_natura' => $part['tax_natura'], 'tax_esigibilita' => $part['tax_esigibilita'],
        ];
    }

    /** Una bozza eliminata dalla fatturazione rende di nuovo fatturabili le sue righe. */
    public function forgetDeletedInvoices(?int $orderId = null): void
    {
        if (! app()->bound(InvoiceDrafter::class)) {
            return;
        }

        $drafter = app(InvoiceDrafter::class);
        OrderInvoice::query()
            ->when($orderId !== null, fn (Builder $query) => $query->where('document_id', $orderId))
            ->get()
            ->filter(fn (OrderInvoice $link): bool => $drafter->label($link->invoice_id) === null)
            ->each->delete();
    }
}
