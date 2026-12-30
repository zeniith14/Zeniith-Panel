<?php

namespace Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;

/** Costo medio di acquisto di un articolo, per il valore delle scorte. */
class StockItemCost extends Model
{
    protected $fillable = ['catalog_item_id', 'average_cost'];

    protected function casts(): array
    {
        return ['average_cost' => 'decimal:8'];
    }
}
