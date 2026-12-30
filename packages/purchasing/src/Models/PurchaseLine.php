<?php

namespace Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseLine extends Model
{
    public $timestamps = false;

    protected $table = 'purchase_order_lines';

    protected $fillable = ['catalog_item_id', 'description', 'quantity', 'unit_price'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function receiptLines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class, 'purchase_order_line_id');
    }

    public function received(): string
    {
        return $this->receiptLines->reduce(fn (string $sum, ReceiptLine $line): string => bcadd($sum, (string) $line->quantity, 4), '0');
    }
}
