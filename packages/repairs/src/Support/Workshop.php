<?php

namespace Modules\Repairs\Support;

use App\Contracts\InvoiceDrafter;
use App\Contracts\StockIssuer;
use App\Models\User;
use App\Support\Sales\LineCalculator;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Repairs\Models\Repair;
use Modules\Repairs\Models\RepairPart;

/** Cambi di stato, scarico dei ricambi e fattura di una riparazione. */
final class Workshop
{
    public function __construct(private readonly SequenceGenerator $sequences, private readonly LineCalculator $calculator) {}

    /** @param  array<string, mixed>  $data */
    public function open(array $data): Repair
    {
        return DB::transaction(fn (): Repair => Repair::query()->create($data + ['number' => $this->sequences->next('repair'), 'status' => 'draft']), 3);
    }

    /** Chiudendo come riparata si scaricano i ricambi, se il magazzino è acceso e scelto. */
    public function move(Repair $repair, string $status, ?int $warehouseId, User $user): void
    {
        DB::transaction(function () use ($repair, $status, $warehouseId, $user): void {
            $locked = Repair::query()->with('parts')->lockForUpdate()->findOrFail($repair->id);
            if (! in_array($status, Repair::TRANSITIONS[$locked->status], true)) {
                throw new InvalidArgumentException('La riparazione non può passare a questo stato.');
            }
            if ($status === 'done' && $warehouseId !== null && app()->bound(StockIssuer::class)) {
                foreach ($locked->parts->whereNotNull('catalog_item_id') as $part) {
                    app(StockIssuer::class)->issue($warehouseId, $part->catalog_item_id, (string) $part->quantity, $locked->number, $user);
                }
            }
            $locked->update(['status' => $status, 'completed_at' => $status === 'done' ? now() : $locked->completed_at]);
        }, 3);
    }

    /** Una sola bozza di fattura per riparazione; in garanzia non si fattura. */
    public function invoice(Repair $repair): int
    {
        if (! app()->bound(InvoiceDrafter::class)) {
            throw new InvalidArgumentException('Accendi il plugin di fatturazione per creare le fatture.');
        }

        return DB::transaction(function () use ($repair): int {
            $locked = Repair::query()->with(['parts.taxRate', 'customer'])->lockForUpdate()->findOrFail($repair->id);
            $drafter = app(InvoiceDrafter::class);
            if ($locked->status !== 'done') {
                throw new InvalidArgumentException('Si fattura solo una riparazione completata.');
            }
            if ($locked->under_warranty) {
                throw new InvalidArgumentException('La riparazione è in garanzia.');
            }
            if ($locked->invoice_id !== null && $drafter->label($locked->invoice_id) !== null) {
                throw new InvalidArgumentException('La fattura esiste già.');
            }
            if ($locked->parts->isEmpty()) {
                throw new InvalidArgumentException('Non ci sono righe da fatturare.');
            }

            $totals = $this->calculator->calculate($locked->parts->map(fn (RepairPart $part): array => [
                'catalog_item_id' => $part->catalog_item_id, 'sku' => null, 'description' => $part->description, 'unit' => null,
                'quantity' => (string) $part->quantity, 'unit_price' => (string) $part->unit_price, 'discount_percent' => '0',
                'tax_rate_id' => $part->tax_rate_id, 'tax_rate' => (string) $part->taxRate->rate,
                'tax_natura' => $part->taxRate->natura, 'tax_esigibilita' => $part->taxRate->esigibilita,
            ])->all());
            $invoiceId = $drafter->draft($locked->customer, "Riparazione {$locked->number}", $totals, null);
            $locked->update(['invoice_id' => $invoiceId]);

            return $invoiceId;
        }, 3);
    }
}
