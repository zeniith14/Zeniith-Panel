<?php

namespace Modules\Rental\Support;

use App\Contracts\InvoiceDrafter;
use App\Support\LocalDate;
use App\Support\Sales\LineCalculator;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Rental\Models\Asset;
use Modules\Rental\Models\Rental;

/** Prenotazioni senza sovrapposizioni, consegna, rientro e fattura. */
final class Desk
{
    public function __construct(private readonly SequenceGenerator $sequences, private readonly LineCalculator $calculator) {}

    /** @param  array{customer_id: int, starts_on: string, ends_on: string, notes?: string|null}  $data */
    public function reserve(Asset $asset, array $data): Rental
    {
        return DB::transaction(function () use ($asset, $data): Rental {
            // Il blocco sul bene impedisce due prenotazioni insieme dello stesso periodo.
            $locked = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $today = LocalDate::today();
            $busy = Rental::query()->where('asset_id', $locked->id)->where(function ($query) use ($data, $today): void {
                $query->where(fn ($booked) => $booked->whereIn('status', ['reserved', 'out'])
                    ->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on']))
                    // Un bene non rientrato in tempo resta occupato almeno fino a oggi.
                    ->orWhere(fn ($late) => $late->where('status', 'out')->whereDate('ends_on', '<', $today)
                        ->whereRaw('? <= ?', [$data['starts_on'], $today->toDateString()]));
            })->first();
            if ($busy !== null) {
                throw new InvalidArgumentException("Il bene è già impegnato dal noleggio {$busy->number}.");
            }

            return Rental::query()->create($data + [
                'asset_id' => $locked->id, 'daily_price' => $locked->daily_price,
                'status' => 'reserved', 'number' => $this->sequences->next('rental'),
            ]);
        }, 3);
    }

    public function move(Rental $rental, string $action): void
    {
        DB::transaction(function () use ($rental, $action): void {
            $locked = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $allowed = ['deliver' => 'reserved', 'cancel' => 'reserved', 'return' => 'out'];
            if ($locked->status !== $allowed[$action]) {
                throw new InvalidArgumentException('Il noleggio è in uno stato che non lo permette.');
            }
            if ($action === 'deliver' && Rental::query()->where('asset_id', $locked->asset_id)->where('status', 'out')->exists()) {
                throw new InvalidArgumentException('Il bene non è ancora rientrato.');
            }
            $locked->update(match ($action) {
                'deliver' => ['status' => 'out', 'delivered_on' => LocalDate::today()],
                'return' => ['status' => 'returned', 'returned_on' => LocalDate::today()],
                'cancel' => ['status' => 'cancelled'],
            });
        }, 3);
    }

    /** Si fattura a bene rientrato, una volta sola. */
    public function invoice(Rental $rental): int
    {
        if (! app()->bound(InvoiceDrafter::class)) {
            throw new InvalidArgumentException('Accendi il plugin di fatturazione per creare le fatture.');
        }

        return DB::transaction(function () use ($rental): int {
            $locked = Rental::query()->with(['asset.taxRate', 'customer'])->lockForUpdate()->findOrFail($rental->id);
            $drafter = app(InvoiceDrafter::class);
            if ($locked->status !== 'returned') {
                throw new InvalidArgumentException('Si fattura dopo il rientro.');
            }
            if ($locked->invoice_id !== null && $drafter->label($locked->invoice_id) !== null) {
                throw new InvalidArgumentException('La fattura esiste già.');
            }
            $totals = $this->calculator->calculate([[
                'catalog_item_id' => null, 'sku' => null, 'unit' => 'giorni',
                'description' => "Noleggio {$locked->asset->name} dal {$locked->starts_on->format('d/m/Y')}",
                'quantity' => (string) $locked->days(), 'unit_price' => (string) $locked->daily_price, 'discount_percent' => '0',
                'tax_rate_id' => $locked->asset->tax_rate_id, 'tax_rate' => (string) $locked->asset->taxRate->rate,
                'tax_natura' => $locked->asset->taxRate->natura, 'tax_esigibilita' => $locked->asset->taxRate->esigibilita,
            ]]);
            $invoiceId = $drafter->draft($locked->customer, "Noleggio {$locked->number}", $totals, null);
            $locked->update(['invoice_id' => $invoiceId]);

            return $invoiceId;
        }, 3);
    }
}
