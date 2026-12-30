<?php

namespace Modules\Shop\Models;

use App\Models\CatalogItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RoundingMode;

class Product extends Model
{
    protected $table = 'shop_products';

    protected $fillable = ['catalog_item_id', 'description', 'is_published'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    /** Prezzo al pubblico, IVA compresa. */
    public function price(): string
    {
        $rate = (string) ($this->item->taxRate?->rate ?? '0');

        return bcround(bcdiv(bcmul((string) $this->item->base_price, bcadd('100', $rate, 2), 10), '100', 10), 2, RoundingMode::HalfAwayFromZero);
    }
}
