<?php

namespace Modules\Sales\Models;

use App\Models\CatalogItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceListItem extends Model
{
    protected $fillable = ['price_list_id', 'catalog_item_id', 'price', 'discount_percent'];

    protected function casts(): array
    {
        return ['price' => 'decimal:8', 'discount_percent' => 'decimal:2'];
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }
}
