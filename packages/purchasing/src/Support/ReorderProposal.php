<?php

namespace Modules\Purchasing\Support;

use App\Contracts\StockShortages;
use App\Models\CatalogItem;
use Modules\Purchasing\Models\PurchaseLine;
use Modules\Purchasing\Models\PurchaseRequest;

/**
 * Cosa ricomprare: quando giacenza più merce in arrivo scende sotto la minima,
 * si propone di tornare alla massima.
 */
final class ReorderProposal
{
    /** @return array<int, array{item: CatalogItem, on_hand: string, incoming: string, min: string, max: string, quantity: string}> */
    public function rows(): array
    {
        if (! app()->bound(StockShortages::class)) {
            return [];
        }

        $rules = collect(app(StockShortages::class)->reorderRules())->keyBy('catalog_item_id');
        $incoming = $this->incoming($rules->keys()->all());
        $items = CatalogItem::query()->whereKey($rules->keys()->all())->where('is_active', true)->orderBy('name')->get();
        $rows = [];

        foreach ($items as $item) {
            $rule = $rules[$item->id];
            $arriving = $incoming[$item->id] ?? '0';
            $forecast = bcadd($rule['on_hand'], $arriving, 4);

            if (bccomp($forecast, $rule['min'], 4) >= 0) {
                continue;
            }

            $rows[$item->id] = [
                'item' => $item, 'on_hand' => $rule['on_hand'], 'incoming' => $arriving,
                'min' => $rule['min'], 'max' => $rule['max'], 'quantity' => bcsub($rule['max'], $forecast, 4),
            ];
        }

        return $rows;
    }

    /**
     * Ordinato e non ancora ricevuto (anche in bozza), più le richieste in attesa: così non si chiede due volte.
     *
     * @param  list<int>  $itemIds
     * @return array<int, string>
     */
    private function incoming(array $itemIds): array
    {
        $totals = [];
        $add = function (int $item, string $quantity) use (&$totals): void {
            $totals[$item] = bcadd($totals[$item] ?? '0', $quantity, 4);
        };

        PurchaseLine::query()
            ->whereIn('catalog_item_id', $itemIds)
            ->whereHas('order', fn ($query) => $query->whereIn('status', ['draft', 'ordered']))
            ->with('receiptLines')
            ->get()
            ->each(function (PurchaseLine $line) use ($add): void {
                // Solo le consegne: la merce resa non torna "in arrivo".
                $delivered = $line->receiptLines->reduce(fn (string $sum, $receipt): string => bccomp((string) $receipt->quantity, '0', 4) > 0 ? bcadd($sum, (string) $receipt->quantity, 4) : $sum, '0');
                $remaining = bcsub((string) $line->quantity, $delivered, 4);
                if (bccomp($remaining, '0', 4) > 0) {
                    $add($line->catalog_item_id, $remaining);
                }
            });

        PurchaseRequest::query()->whereIn('catalog_item_id', $itemIds)->where('status', 'pending')->get()
            ->each(fn (PurchaseRequest $request) => $add($request->catalog_item_id, (string) $request->quantity));

        return $totals;
    }
}
