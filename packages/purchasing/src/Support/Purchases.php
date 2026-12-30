<?php

namespace Modules\Purchasing\Support;

use App\Contracts\StockIssuer;
use App\Contracts\StockReceiver;
use App\Models\CatalogItem;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Purchasing\Models\PurchaseLine;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\Receipt;

/** Ordini ai fornitori: scrittura, conferma e ricezione. */
final class Purchases
{
    public function __construct(private readonly SequenceGenerator $sequences) {}

    /**
     * Crea o riscrive una bozza.
     *
     * @param  array{supplier_id: int|string, expected_on?: string|null, notes?: string|null, lines: list<array{catalog_item_id?: int|string|null, description?: string|null, quantity: string, unit_price?: string|null}>}  $data
     */
    public function save(PurchaseOrder $order, array $data, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $data, $user): PurchaseOrder {
            if ($order->exists) {
                $order = $this->locked($order);
                if ($order->status !== 'draft') {
                    throw new InvalidArgumentException('Un ordine confermato non si modifica più.');
                }
            } else {
                $order->fill(['number' => $this->sequences->next('purchase'), 'ordered_on' => LocalDate::today(), 'created_by_id' => $user->id]);
            }

            $order->fill([
                'supplier_id' => $data['supplier_id'],
                'expected_on' => $data['expected_on'] ?? null,
                'notes' => $data['notes'] ?? null,
            ])->save();

            $items = CatalogItem::query()->findMany(array_filter(array_column($data['lines'], 'catalog_item_id')))->keyBy('id');
            $order->lines()->delete();
            $order->lines()->createMany(array_map(function (array $line) use ($items): array {
                $item = filled($line['catalog_item_id'] ?? null) ? $items->get((int) $line['catalog_item_id']) : null;

                return [
                    'catalog_item_id' => $item?->id,
                    'description' => filled($line['description'] ?? null) ? trim($line['description']) : $item?->name,
                    'quantity' => $line['quantity'],
                    'unit_price' => filled($line['unit_price'] ?? null) ? $line['unit_price'] : $this->lastPrice($item?->id),
                ];
            }, $data['lines']));

            return $order;
        }, 3);
    }

    /** Ultimo prezzo pagato per una voce, da proporre quando non lo si scrive. */
    public function lastPrice(?int $itemId): string
    {
        return $itemId === null ? '0' : (string) (PurchaseLine::query()->where('catalog_item_id', $itemId)->latest('id')->value('unit_price') ?? '0');
    }

    public function changeStatus(PurchaseOrder $order, string $status): void
    {
        DB::transaction(function () use ($order, $status): void {
            $order = $this->locked($order);

            $allowed = match ($status) {
                'ordered' => $order->status === 'draft',
                // Con merce già arrivata l'ordine non si annulla.
                'cancelled' => $order->status !== 'cancelled' && ! $order->receipts()->exists(),
                default => false,
            };

            if (! $allowed) {
                throw new InvalidArgumentException('Questo ordine non può cambiare stato.');
            }

            $order->update(['status' => $status, ...$status === 'ordered' ? ['ordered_on' => LocalDate::today()] : []]);
        });
    }

    /**
     * Registra la merce arrivata e la carica in magazzino. Tutto o niente.
     *
     * @param  array<int, string|float|null>  $quantities  id riga => quantità
     */
    public function receive(PurchaseOrder $order, array $quantities, string $date, ?int $warehouseId, ?string $document, User $user): Receipt
    {
        return DB::transaction(function () use ($order, $quantities, $date, $warehouseId, $document, $user): Receipt {
            $order = $this->locked($order);
            if ($order->status !== 'ordered') {
                throw new InvalidArgumentException('Si riceve la merce solo di un ordine confermato.');
            }

            $chosen = [];
            foreach ($order->lines()->with('receiptLines')->get() as $line) {
                $quantity = bcadd((string) ($quantities[$line->id] ?? '0'), '0', 4);
                if (bccomp($quantity, '0', 4) === 0) {
                    continue;
                }
                if (bccomp($quantity, '0', 4) < 0 || bccomp(bcadd($line->received(), $quantity, 4), (string) $line->quantity, 4) > 0) {
                    throw new InvalidArgumentException("«{$line->description}»: è più di quanto resta da ricevere.");
                }
                $chosen[] = [$line, $quantity];
            }

            if ($chosen === []) {
                throw new InvalidArgumentException('Indica almeno una quantità arrivata.');
            }

            $receipt = Receipt::query()->create([
                'number' => $this->sequences->next('receipt'),
                'purchase_order_id' => $order->id,
                'received_on' => $date,
                'supplier_document' => $document,
                'created_by_id' => $user->id,
            ]);

            foreach ($chosen as [$line, $quantity]) {
                $receipt->lines()->create(['purchase_order_line_id' => $line->id, 'quantity' => $quantity]);

                if ($warehouseId !== null && $line->catalog_item_id !== null && app()->bound(StockReceiver::class)) {
                    app(StockReceiver::class)->receive($warehouseId, $line->catalog_item_id, $quantity, (string) $line->unit_price, $receipt->number, $user);
                }
            }

            return $receipt;
        }, 3);
    }

    /**
     * Merce rimandata al fornitore: una ricezione in negativo, che scarica il
     * magazzino e torna "da ricevere" sull'ordine.
     *
     * @param  array<int, string|float|null>  $quantities  id riga => quantità resa
     */
    public function returnGoods(PurchaseOrder $order, array $quantities, ?int $warehouseId, string $reason, User $user): Receipt
    {
        return DB::transaction(function () use ($order, $quantities, $warehouseId, $reason, $user): Receipt {
            $order = $this->locked($order);

            $chosen = [];
            foreach ($order->lines()->with('receiptLines')->get() as $line) {
                $quantity = bcadd((string) ($quantities[$line->id] ?? '0'), '0', 4);
                if (bccomp($quantity, '0', 4) === 0) {
                    continue;
                }
                if (bccomp($quantity, '0', 4) < 0 || bccomp($quantity, $line->received(), 4) > 0) {
                    throw new InvalidArgumentException("«{$line->description}»: non puoi rendere più di quanto hai ricevuto.");
                }
                $chosen[] = [$line, $quantity];
            }

            if ($chosen === []) {
                throw new InvalidArgumentException('Indica almeno una quantità da rendere.');
            }

            $receipt = Receipt::query()->create([
                'number' => $this->sequences->next('receipt'),
                'purchase_order_id' => $order->id,
                'received_on' => LocalDate::today(),
                'supplier_document' => "Reso: {$reason}",
                'created_by_id' => $user->id,
            ]);

            foreach ($chosen as [$line, $quantity]) {
                $receipt->lines()->create(['purchase_order_line_id' => $line->id, 'quantity' => "-{$quantity}"]);

                if ($warehouseId !== null && $line->catalog_item_id !== null && app()->bound(StockIssuer::class)) {
                    app(StockIssuer::class)->issue($warehouseId, $line->catalog_item_id, $quantity, $receipt->number, $user);
                }
            }

            return $receipt;
        }, 3);
    }

    private function locked(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
    }
}
