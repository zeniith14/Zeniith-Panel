<?php

namespace Modules\Warehouse\Models;

use App\Models\CatalogItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLevel extends Model
{
    protected $fillable = ['warehouse_id', 'catalog_item_id', 'quantity', 'min_quantity', 'max_quantity', 'version'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'min_quantity' => 'decimal:4', 'max_quantity' => 'decimal:4', 'version' => 'integer'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function isBelowMinimum(): bool
    {
        return bccomp((string) $this->quantity, (string) $this->min_quantity, 4) < 0;
    }
}
