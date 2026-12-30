<?php

namespace Modules\Warehouse\Support;

use App\Contracts\StockShortages;
use Modules\Warehouse\Models\StockLevel;

final class WarehouseStockShortages implements StockShortages
{
    public function reorderRules(): array
    {
        return StockLevel::query()->get()
            ->groupBy('catalog_item_id')
            ->map(function ($levels, int $itemId): array {
                $sum = fn (callable $value): string => $levels->reduce(fn (string $total, StockLevel $level): string => bcadd($total, (string) $value($level), 4), '0');
                $min = $sum(fn (StockLevel $level) => $level->min_quantity);
                // Senza massima (o più bassa della minima) si riordina fino alla minima.
                $max = $sum(fn (StockLevel $level) => bccomp((string) ($level->max_quantity ?? '0'), (string) $level->min_quantity, 4) > 0 ? $level->max_quantity : $level->min_quantity);

                return ['catalog_item_id' => $itemId, 'on_hand' => $sum(fn (StockLevel $level) => $level->quantity), 'min' => $min, 'max' => $max];
            })
            ->filter(fn (array $rule): bool => bccomp($rule['min'], '0', 4) > 0)
            ->values()
            ->all();
    }
}
