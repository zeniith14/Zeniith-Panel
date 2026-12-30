<?php

namespace Modules\Pos\Support;

use App\Contracts\StockIssuer;
use App\Models\CatalogItem;
use App\Models\User;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\Session;
use RoundingMode;

/** La cassa: prezzi letti dal catalogo (mai dal browser), incasso, scarico e chiusura. */
final class Till
{
    public function __construct(private readonly SequenceGenerator $sequences) {}

    /** Prezzo al banco, IVA compresa. */
    public function priceOf(CatalogItem $item): string
    {
        $rate = (string) ($item->taxRate?->rate ?? '0');

        return bcround(bcdiv(bcmul((string) $item->base_price, bcadd('100', $rate, 2), 10), '100', 10), 2, RoundingMode::HalfAwayFromZero);
    }

    /**
     * @param  list<array{catalog_item_id: int|string, quantity: string}>  $rows
     * @return array{lines: list<array<string, mixed>>, total: string, tax_total: string}
     */
    public function price(array $rows): array
    {
        $items = CatalogItem::query()->with('taxRate')->whereIn('id', array_column($rows, 'catalog_item_id'))->where('is_active', true)->get()->keyBy('id');
        $lines = [];
        $total = '0.00';
        $groups = [];
        foreach ($rows as $row) {
            $item = $items->get((int) $row['catalog_item_id']) ?? throw new InvalidArgumentException('Un articolo non è più in vendita.');
            $price = $this->priceOf($item);
            $rate = bcadd((string) ($item->taxRate?->rate ?? '0'), '0', 2);
            $amount = bcround(bcmul($price, (string) $row['quantity'], 6), 2, RoundingMode::HalfAwayFromZero);
            $lines[] = ['catalog_item_id' => $item->id, 'description' => $item->name, 'quantity' => (string) $row['quantity'], 'price' => $price, 'tax_rate' => $rate, 'amount' => bcadd($amount, '0', 2)];
            $total = bcadd($total, $amount, 2);
            $groups[$rate] = bcadd($groups[$rate] ?? '0', $amount, 2);
        }
        // IVA scorporata per aliquota dal totale ivato.
        $tax = '0.00';
        foreach ($groups as $rate => $gross) {
            $tax = bcadd($tax, bcround(bcdiv(bcmul($gross, (string) $rate, 6), bcadd('100', (string) $rate, 2), 8), 2, RoundingMode::HalfAwayFromZero), 2);
        }

        return ['lines' => $lines, 'total' => $total, 'tax_total' => $tax];
    }

    /** Il conto aperto di un tavolo si riscrive finché non viene incassato. */
    public function park(Session $session, string $table, array $rows, User $user): Sale
    {
        return DB::transaction(function () use ($session, $table, $rows, $user): Sale {
            $this->lockOpen($session);
            $sale = $session->sales()->where('status', 'open')->where('table_name', $table)->first()
                ?? new Sale(['session_id' => $session->id, 'table_name' => $table, 'status' => 'open']);
            $sale->fill($this->price($rows) + ['user_id' => $user->id])->save();

            return $sale;
        }, 3);
    }

    /** @param  list<array{catalog_item_id: int|string, quantity: string}>  $rows */
    public function pay(Session $session, ?string $table, array $rows, string $payment, ?string $received, User $user): Sale
    {
        return DB::transaction(function () use ($session, $table, $rows, $payment, $received, $user): Sale {
            $this->lockOpen($session);
            $priced = $this->price($rows);
            if ($payment === 'cash' && $received !== null && bccomp($received, $priced['total'], 2) < 0) {
                throw new InvalidArgumentException('I contanti ricevuti sono meno del totale.');
            }
            $sale = ($table !== null ? $session->sales()->where('status', 'open')->where('table_name', $table)->first() : null)
                ?? new Sale(['session_id' => $session->id, 'table_name' => $table]);
            $sale->fill($priced + [
                'status' => 'paid', 'number' => $this->sequences->next('pos_sale'), 'payment' => $payment,
                'received' => $payment === 'cash' ? ($received ?? $priced['total']) : null, 'user_id' => $user->id, 'paid_at' => now(),
            ])->save();

            $warehouseId = $session->register->warehouse_id;
            if ($warehouseId !== null && app()->bound(StockIssuer::class)) {
                foreach ($priced['lines'] as $line) {
                    app(StockIssuer::class)->issue($warehouseId, $line['catalog_item_id'], $line['quantity'], $sale->number, $user);
                }
            }

            return $sale;
        }, 3);
    }

    /** Contanti attesi: fondo iniziale più vendite in contanti. */
    public function expectedCash(Session $session): string
    {
        return $session->sales()->where('status', 'paid')->where('payment', 'cash')->pluck('total')
            ->reduce(fn (string $sum, $total): string => bcadd($sum, (string) $total, 2), (string) $session->opening_cash);
    }

    public function close(Session $session, string $counted): void
    {
        DB::transaction(function () use ($session, $counted): void {
            $locked = $this->lockOpen($session);
            if ($locked->sales()->where('status', 'open')->exists()) {
                throw new InvalidArgumentException('Ci sono tavoli ancora da incassare.');
            }
            $locked->update(['counted_cash' => $counted, 'expected_cash' => $this->expectedCash($locked), 'closed_at' => now()]);
        }, 3);
    }

    private function lockOpen(Session $session): Session
    {
        $locked = Session::query()->lockForUpdate()->findOrFail($session->id);
        if ($locked->closed_at !== null) {
            throw new InvalidArgumentException('La cassa è chiusa.');
        }

        return $locked;
    }
}
