<?php

namespace Modules\Warehouse\Support;

use App\Models\Asset;
use App\Models\CatalogItem;
use App\Models\CustomerSite;
use App\Models\User;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Warehouse\Models\StockItemCost;
use Modules\Warehouse\Models\StockLevel;
use Modules\Warehouse\Models\StockMovement;
use Modules\Warehouse\Models\StockUnit;

/**
 * L'unico modo di cambiare le giacenze: movimento, saldo e seriali si
 * scrivono nella stessa transazione, oppure niente.
 */
final class StockLedger
{
    public function __construct(private readonly SequenceGenerator $sequences) {}

    /**
     * @param  array{type: string, catalog_item_id: int|string, warehouse_id: int|string, to_warehouse_id?: int|string|null, quantity?: string|null, unit_cost?: string|null, reason: string, reference_type?: string|null, reference?: string|null, customer_site_id?: int|string|null, asset_profile_id?: int|string|null, units?: list<array{serial: string, mac: string|null}>}  $data
     *
     * @throws InvalidArgumentException se il movimento non è possibile.
     */
    public function record(array $data, ?User $user = null): StockMovement
    {
        return DB::transaction(function () use ($data, $user): StockMovement {
            $type = $data['type'];
            $item = CatalogItem::query()->lockForUpdate()->findOrFail($data['catalog_item_id']);

            if ($item->type->value !== 'product') {
                throw new InvalidArgumentException('In magazzino vanno solo i prodotti del catalogo.');
            }

            $units = $data['units'] ?? [];
            $serialized = StockUnit::query()->where('catalog_item_id', $item->id)->exists();

            if ($units !== [] && ! $serialized && StockLevel::query()->where('catalog_item_id', $item->id)->where('quantity', '>', 0)->exists()) {
                throw new InvalidArgumentException('Questo articolo ha giacenze senza seriale: portale a zero prima di usare i seriali.');
            }

            if ($units === [] && $serialized) {
                throw new InvalidArgumentException('Questo articolo si muove per numero di serie: indica i seriali.');
            }

            $quantity = $this->quantity($type, (string) ($data['quantity'] ?? ''), count($units));
            $warehouse = (int) $data['warehouse_id'];
            $destination = $type === 'transfer' ? (int) ($data['to_warehouse_id'] ?? 0) : null;

            if ($type === 'transfer' && ($destination === 0 || $destination === $warehouse)) {
                throw new InvalidArgumentException('Scegli un magazzino di destinazione diverso.');
            }

            $site = $type === 'out' && ! empty($data['customer_site_id'])
                ? CustomerSite::query()->findOrFail($data['customer_site_id']) : null;

            $changes = match ($type) {
                'in', 'return', 'adjustment' => [$warehouse => $quantity],
                'out' => [$warehouse => bcmul($quantity, '-1', 4)],
                'transfer' => [$warehouse => bcmul($quantity, '-1', 4), $destination => $quantity],
                default => throw new InvalidArgumentException('Tipo di movimento sconosciuto.'),
            };
            // Sempre nello stesso ordine, per non bloccarsi a vicenda.
            ksort($changes);

            if ($type === 'in' && filled($data['unit_cost'] ?? null)) {
                $this->averageCost($item->id, $quantity, (string) $data['unit_cost']);
            }

            foreach ($changes as $warehouseId => $delta) {
                $this->apply($warehouseId, $item->id, $delta);
            }

            $movement = StockMovement::query()->create([
                'number' => $this->sequences->next('stock_movement'),
                'type' => $type,
                'catalog_item_id' => $item->id,
                'warehouse_id' => $warehouse,
                'to_warehouse_id' => $destination,
                'quantity' => $quantity,
                'unit_cost' => $data['unit_cost'] ?? null,
                'reason' => $data['reason'],
                'reference_type' => $data['reference_type'] ?? null,
                'reference' => $data['reference'] ?? null,
                'customer_id' => $site?->customer_id,
                'user_id' => $user?->id,
            ]);

            if ($units !== []) {
                $moved = $this->moveUnits($type, $quantity, $item, $warehouse, $destination, $units);
                $movement->units()->attach($moved->modelKeys());

                if ($site !== null) {
                    $this->install($moved, $site, $data['asset_profile_id'] ?? null, $movement->number);
                }
            }

            return $movement;
        }, 3);
    }

    /**
     * Costo medio mobile: ogni carico con un costo lo aggiorna, in base a ciò
     * che c'è già. Va chiamato prima di aggiornare le giacenze.
     */
    private function averageCost(int $itemId, string $quantity, string $unitCost): void
    {
        $onHand = (string) StockLevel::query()->where('catalog_item_id', $itemId)->sum('quantity');
        $current = StockItemCost::query()->where('catalog_item_id', $itemId)->value('average_cost');

        $average = $current === null || bccomp($onHand, '0', 4) <= 0
            ? $unitCost
            : bcdiv(bcadd(bcmul($onHand, (string) $current, 12), bcmul($quantity, $unitCost, 12), 12), bcadd($onHand, $quantity, 4), 8);

        StockItemCost::query()->updateOrCreate(['catalog_item_id' => $itemId], ['average_cost' => $average]);
    }

    private function quantity(string $type, string $written, int $serials): string
    {
        if ($serials > 0) {
            // Nelle rettifiche il segno si scrive nella quantità.
            return bcadd((string) ($type === 'adjustment' && str_starts_with($written, '-') ? -$serials : $serials), '0', 4);
        }

        if (! is_numeric($written)) {
            throw new InvalidArgumentException('Indica la quantità.');
        }

        $quantity = bcadd($written, '0', 4);
        $sign = bccomp($quantity, '0', 4);

        if ($sign === 0 || ($sign < 0 && $type !== 'adjustment')) {
            throw new InvalidArgumentException('La quantità deve essere maggiore di zero.');
        }

        return $quantity;
    }

    private function apply(int $warehouseId, int $itemId, string $delta): void
    {
        StockLevel::query()->insertOrIgnore([
            'warehouse_id' => $warehouseId, 'catalog_item_id' => $itemId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $level = StockLevel::query()->where('warehouse_id', $warehouseId)->where('catalog_item_id', $itemId)->lockForUpdate()->sole();
        $quantity = bcadd((string) $level->quantity, $delta, 4);

        if (bccomp($quantity, '0', 4) < 0) {
            throw new InvalidArgumentException('Giacenza insufficiente: ce ne sono '.((float) $level->quantity).'.');
        }

        // La versione nella condizione vale anche dove il blocco è ignorato (SQLite).
        $written = StockLevel::query()->whereKey($level->id)->where('version', $level->version)
            ->update(['quantity' => $quantity, 'version' => $level->version + 1]);

        if ($written !== 1) {
            throw new InvalidArgumentException('La giacenza è cambiata nel frattempo: riprova.');
        }
    }

    /**
     * @param  list<array{serial: string, mac: string|null}>  $units
     * @return \Illuminate\Database\Eloquent\Collection<int, StockUnit>
     */
    private function moveUnits(string $type, string $quantity, CatalogItem $item, int $warehouse, ?int $destination, array $units): Collection
    {
        $adds = $type === 'in' || $type === 'return' || ($type === 'adjustment' && bccomp($quantity, '0', 4) > 0);
        $moved = [];

        foreach ($units as ['serial' => $serial, 'mac' => $mac]) {
            $unit = StockUnit::query()->where('catalog_item_id', $item->id)->where('serial_number', $serial)->lockForUpdate()->first();

            if ($adds) {
                if ($unit?->status === 'in_stock') {
                    throw new InvalidArgumentException("Il seriale {$serial} è già in magazzino.");
                }

                $unit ??= new StockUnit(['catalog_item_id' => $item->id, 'serial_number' => $serial]);
                $this->uninstall($unit);
                $unit->fill(['warehouse_id' => $warehouse, 'status' => 'in_stock', 'mac_address' => $mac ?? $unit->mac_address])->save();
            } else {
                if ($unit === null || $unit->status !== 'in_stock' || $unit->warehouse_id !== $warehouse) {
                    throw new InvalidArgumentException("Il seriale {$serial} non è in questo magazzino.");
                }

                $unit->update($type === 'transfer'
                    ? ['warehouse_id' => $destination]
                    : ['warehouse_id' => null, 'status' => 'out']);
            }

            $moved[] = $unit;
        }

        return StockUnit::query()->findMany(array_map(fn (StockUnit $unit): int => $unit->id, $moved));
    }

    /** @param  \Illuminate\Database\Eloquent\Collection<int, StockUnit>  $units */
    private function install(Collection $units, CustomerSite $site, int|string|null $profileId, string $movement): void
    {
        if (empty($profileId)) {
            throw new InvalidArgumentException('Per installare presso il cliente scegli il tipo di apparato.');
        }

        foreach ($units as $unit) {
            $asset = Asset::query()->where('serial_number', $unit->serial_number)->lockForUpdate()->first()
                ?? new Asset(['serial_number' => $unit->serial_number, 'asset_profile_id' => $profileId]);

            if ($asset->exists && $asset->currentAssignment()->exists()) {
                throw new InvalidArgumentException("L'apparato {$unit->serial_number} risulta già installato.");
            }

            $asset->fill(['mac_address' => $unit->mac_address ?? $asset->mac_address, 'status' => 'deployed'])->save();
            $asset->assignments()->create(['customer_site_id' => $site->id, 'assigned_at' => now(), 'notes' => "Scarico {$movement}"]);
            $unit->update(['status' => 'installed', 'asset_id' => $asset->id]);
        }
    }

    /** Un pezzo che rientra chiude l'installazione presso il cliente. */
    private function uninstall(StockUnit $unit): void
    {
        if ($unit->asset_id === null || ($asset = Asset::query()->find($unit->asset_id)) === null) {
            return;
        }

        $asset->currentAssignment()->update(['unassigned_at' => now()]);
        $asset->update(['status' => 'in_stock']);
    }
}
