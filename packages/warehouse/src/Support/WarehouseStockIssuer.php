<?php

namespace Modules\Warehouse\Support;

use App\Contracts\StockIssuer;
use App\Contracts\StockReceiver;
use App\Models\CatalogItem;
use App\Models\User;
use Modules\Warehouse\Models\StockItemCost;
use Modules\Warehouse\Models\StockLevel;
use Modules\Warehouse\Models\Warehouse;

/** Lo scarico chiesto dagli altri moduli, sempre attraverso il registro movimenti. */
final class WarehouseStockIssuer implements StockIssuer, StockReceiver
{
    public function __construct(private readonly StockLedger $ledger) {}

    public function warehouses(): array
    {
        return Warehouse::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function issue(int $warehouseId, int $catalogItemId, string $quantity, string $reference, User $user): void
    {
        if (CatalogItem::query()->find($catalogItemId)?->type->value !== 'product') {
            return;
        }

        $this->ledger->record([
            'type' => 'out',
            'catalog_item_id' => $catalogItemId,
            'warehouse_id' => $warehouseId,
            'quantity' => $quantity,
            'reason' => "Consegna {$reference}",
            'reference_type' => 'delivery',
            'reference' => $reference,
        ], $user);
    }

    public function receive(int $warehouseId, int $catalogItemId, string $quantity, string $unitCost, string $reference, User $user): void
    {
        if (CatalogItem::query()->find($catalogItemId)?->type->value !== 'product') {
            return;
        }

        $this->ledger->record([
            'type' => 'in',
            'catalog_item_id' => $catalogItemId,
            'warehouse_id' => $warehouseId,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'reason' => "Ricezione {$reference}",
            'reference_type' => 'receipt',
            'reference' => $reference,
        ], $user);
    }

    public function shortages(): array
    {
        return StockLevel::query()->get()->filter->isBelowMinimum()
            ->groupBy('catalog_item_id')
            ->map(fn ($levels): string => $levels->reduce(
                fn (string $sum, StockLevel $level): string => bcadd($sum, bcsub((string) $level->min_quantity, (string) $level->quantity, 4), 4), '0',
            ))->all();
    }

    public function unitCost(int $catalogItemId): string
    {
        return (string) (StockItemCost::query()->where('catalog_item_id', $catalogItemId)->value('average_cost') ?? '0');
    }
}
