<?php

namespace Modules\Warehouse\Models;

use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;

/** Il registro di magazzino: si aggiunge soltanto, per correggere si fa una rettifica. */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    /** @var array<string, string> */
    public const TYPES = [
        'in' => 'Carico',
        'out' => 'Scarico',
        'transfer' => 'Trasferimento',
        'return' => 'Reso',
        'adjustment' => 'Rettifica',
    ];

    /** @var array<string, string> */
    public const REFERENCES = [
        'order' => 'Ordine',
        'work_order' => 'Ordine di lavoro',
        'ticket' => 'Ticket',
        'asset' => 'Apparato',
        'delivery' => 'Consegna',
        'receipt' => 'Ricezione',
        'other' => 'Altro',
    ];

    protected $fillable = [
        'number', 'type', 'catalog_item_id', 'warehouse_id', 'to_warehouse_id', 'quantity',
        'unit_cost', 'reason', 'reference_type', 'reference', 'customer_id', 'user_id',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un movimento di magazzino non si modifica.'));
        static::deleting(fn () => throw new LogicException('Un movimento di magazzino non si elimina.'));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(StockUnit::class, 'stock_movement_units');
    }
}
