<?php

namespace Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptLine extends Model
{
    public $timestamps = false;

    protected $table = 'purchase_receipt_lines';

    protected $fillable = ['purchase_order_line_id', 'quantity'];

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseLine::class, 'purchase_order_line_id');
    }
}
