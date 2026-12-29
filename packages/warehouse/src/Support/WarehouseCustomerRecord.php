<?php

namespace Modules\Warehouse\Support;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use Modules\Warehouse\Models\StockMovement;

/** Il materiale consegnato nella cronologia del cliente. */
final class WarehouseCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'warehouse.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        return [];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        return StockMovement::query()->where('customer_id', $customer->id)->with(['item', 'units', 'user'])
            ->latest()->latest('id')->limit($limit)->get()
            ->map(fn (StockMovement $movement): CustomerEvent => new CustomerEvent(
                key: "stock-{$movement->id}",
                icon: 'box',
                title: "Materiale consegnato: {$movement->item->name} × ".((float) $movement->quantity),
                at: $movement->created_at,
                text: trim($movement->number.' '.$movement->units->pluck('serial_number')->implode(', ')),
                author: $movement->user?->name,
                url: route('warehouse.items.show', $movement->catalog_item_id),
            ));
    }
}
