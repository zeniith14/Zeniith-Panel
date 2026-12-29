<?php

namespace Modules\Warehouse\Models;

use App\Models\CatalogItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un pezzo con numero di serie. */
class StockUnit extends Model
{
    protected $fillable = ['catalog_item_id', 'warehouse_id', 'serial_number', 'mac_address', 'status', 'asset_id'];

    /** @var array<string, string> */
    public const STATUSES = ['in_stock' => 'In magazzino', 'out' => 'Uscito', 'installed' => 'Installato'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
