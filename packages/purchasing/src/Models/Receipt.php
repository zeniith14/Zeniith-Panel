<?php

namespace Modules\Purchasing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Merce arrivata per un ordine, anche solo in parte. */
class Receipt extends Model
{
    protected $table = 'purchase_receipts';

    protected $fillable = ['number', 'purchase_order_id', 'received_on', 'supplier_document', 'created_by_id'];

    protected function casts(): array
    {
        return ['received_on' => 'immutable_date'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class, 'purchase_receipt_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
